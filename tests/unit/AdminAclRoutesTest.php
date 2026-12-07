<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\Context;
use Symfony\Component\Finder\Finder;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Checks on the server side what the roles of the administration allow: every route that guards itself with
 * `_acl` must be open for the matching role of acl/index.js and closed for the weaker ones.
 */
class AdminAclRoutesTest extends TestCase
{
    private const ROLES = [ 'viewer', 'editor', 'creator', 'deleter' ];

    private const ENTITY = 'payone_commerce_platform_payment_profile';

    /** The role that is meant to be the first one allowed to run an operation. */
    private const LOWEST_ROLE = [ 'read' => 'viewer', 'update' => 'editor', 'create' => 'creator', 'delete' => 'deleter' ];

    public function testEveryRouteIsClosedWithoutPermissionsAndOpenForItsLowestRole(): void
    {
        $checked = 0;

        foreach ($this->routes() as $name => $privileges) {
            self::assertFalse($this->allowed([], $privileges), sprintf('%s must not be open without permissions.', $name));

            $profileOnly = [] === array_filter($privileges, static fn (string $privilege): bool => !str_starts_with($privilege, self::ENTITY . ':'));

            if (!$profileOnly) {
                continue;
            }
            $lowest = $this->lowestRole($privileges);

            foreach (self::ROLES as $role) {
                $expected = array_search($role, self::ROLES, true) >= array_search($lowest, self::ROLES, true);
                self::assertSame(
                    $expected,
                    $this->allowed($this->roleBundle('pcp_payment_profile', $role), $privileges),
                    sprintf('Role %s on %s (needs %s).', $role, $name, implode(', ', $privileges)),
                );
            }
            ++$checked;
        }

        self::assertGreaterThanOrEqual(5, $checked);
    }

    public function testTheProfileRolesDoNotHandOutOrderRights(): void
    {
        foreach (self::ROLES as $role) {
            foreach ($this->roleBundle('pcp_payment_profile', $role) as $privilege) {
                self::assertStringStartsNotWith('order', $privilege, 'Order rights belong to the shop roles, not to the profile roles.');
                self::assertStringStartsNotWith('order_transaction', $privilege);
            }
        }

        // The aftersales actions stay with the order editor, whatever the profile rights are.
        $actions = $this->routes()['api.action.pcp.aftersales'];
        self::assertFalse($this->allowed($this->roleBundle('pcp_payment_profile', 'deleter'), $actions));
        self::assertTrue($this->allowed([ 'order:update', 'order_transaction:update' ], $actions));
        // Status reconciliation transitions the transaction, so reading the order is not enough.
        self::assertFalse($this->allowed([ 'order:read' ], $this->routes()['api.action.pcp.refresh']));
        // The order editor role must be enough: it grants order:update, but not order_transaction:update.
        self::assertSame([ 'order:update' ], $this->routes()['api.action.pcp.refresh']);
    }

    public function testTheConnectionTestNoLongerNeedsTheRightToWriteTheSystemConfig(): void
    {
        $routes = $this->routes();

        foreach ([ 'api.action.payone_commerce_platform.test_payment_method_connection', 'api.action.payone_commerce_platform.test_all_payment_methods_connection' ] as $name) {
            self::assertSame([ self::ENTITY . ':update' ], $routes[$name]);
        }
        self::assertNotContains('system_config:read', $this->roleBundle('pcp_payment_profile', 'deleter'));
    }

    /**
     * @return array<string, list<string>> The privileges each route with `_acl` requires, by route name
     */
    private function routes(): array
    {
        $routes = [];

        foreach ((new Finder())->files()->in(__DIR__ . '/../../src')->name('*Controller.php') as $file) {
            $class = 'PayoneCommercePlatform\\Shopware6\\' . str_replace([ '/', '.php' ], [ '\\', '' ], $file->getRelativePathname());

            foreach ((new \ReflectionClass($class))->getMethods() as $method) {
                foreach ($method->getAttributes(Route::class) as $attribute) {
                    $route = $attribute->newInstance();
                    /** @var list<string> $acl */
                    $acl = $route->getDefaults()['_acl'] ?? [];

                    if ([] !== $acl) {
                        $routes[(string) $route->getName()] = $acl;
                    }
                }
            }
        }

        return $routes;
    }

    /** @param list<string> $privileges */
    private function lowestRole(array $privileges): string
    {
        $lowest = 'viewer';

        foreach ($privileges as $privilege) {
            $role = self::LOWEST_ROLE[explode(':', $privilege)[1]];

            if (array_search($role, self::ROLES, true) > array_search($lowest, self::ROLES, true)) {
                $lowest = $role;
            }
        }

        return $lowest;
    }

    /**
     * @param list<string> $granted
     * @param list<string> $required
     */
    private function allowed(array $granted, array $required): bool
    {
        $source = new AdminApiSource(null);
        $source->setPermissions($granted);
        $context = new Context($source);

        foreach ($required as $privilege) {
            if (!$context->isAllowed($privilege)) {
                return false;
            }
        }

        return true;
    }

    /**
     * The privileges of a role of acl/index.js including the ones of the roles it depends on.
     *
     * @return list<string>
     */
    private function roleBundle(string $key, string $role): array
    {
        $mapping = (string) file_get_contents(__DIR__ . '/../../src/Resources/app/administration/src/acl/index.js');
        $entry   = substr($mapping, (int) strpos($mapping, "key: '" . $key . "'"));
        $next    = strpos($entry, 'addPrivilegeMappingEntry', 1);
        $entry   = false === $next ? $entry : substr($entry, 0, $next);
        preg_match(
            '/\b' . $role . ': \{\s*(?:\/\/[^\n]*\n\s*)*privileges: \[(.*?)\],\s*dependencies: \[(.*?)\],?\s*\}/s',
            $entry,
            $block,
        );
        self::assertNotEmpty($block, sprintf('Role %s.%s is not defined.', $key, $role));
        preg_match_all('/\'([a-z_]+:[a-z]+)\'/', $block[1], $privileges);
        preg_match_all('/\'' . $key . '\.([a-z]+)\'/', $block[2], $dependencies);
        $bundle = $privileges[1];

        foreach ($dependencies[1] as $dependency) {
            $bundle = [ ...$bundle, ...$this->roleBundle($key, $dependency) ];
        }

        return array_values(array_unique($bundle));
    }
}
