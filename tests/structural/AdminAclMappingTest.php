<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Tests\Structural;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

class AdminAclMappingTest extends TestCase
{
    private const ADMIN = __DIR__ . '/../../src/Resources/app/administration/src';

    public function testPrivilegesOfThePluginsEntitiesRequiredByRoutesAreGrantedByARole(): void
    {
        $mapping = (string) file_get_contents(self::ADMIN . '/acl/index.js');
        $used    = [];

        foreach ((new Finder())->files()->in(__DIR__ . '/../../src')->name('*Controller.php') as $file) {
            preg_match_all('/\'_acl\' => \[([^\]]*)\]/', $file->getContents(), $matches);

            foreach ($matches[1] as $list) {
                preg_match_all('/\'(payone_commerce_platform_[a-z_]+:[a-z]+)\'/', $list, $privileges);
                $used = [ ...$used, ...$privileges[1] ];
            }
        }

        self::assertNotSame([], $used);

        foreach (array_unique($used) as $privilege) {
            self::assertStringContainsString(
                sprintf('\'%s\'', $privilege),
                $mapping,
                sprintf('No role of the administration grants "%s", which a route requires.', $privilege),
            );
        }
    }

    public function testThePrivilegesServiceIsNotDestructuredBecauseItsMethodsNeedTheirInstance(): void
    {
        // The methods use `this`; called detached they throw while the bundle loads and no module registers.
        foreach ((new Finder())->files()->in(self::ADMIN)->name('*.js') as $file) {
            self::assertDoesNotMatchRegularExpression(
                '/const\s*\{[^}]*\}\s*=\s*Shopware\.Service\(\s*[\'"]privileges[\'"]\s*\)/',
                $file->getContents(),
                sprintf('%s destructures the privileges service, which loses `this`.', $file->getRelativePathname()),
            );
        }
    }

    public function testEveryRoleKeyUsedByTheAdministrationIsRegisteredAndTranslated(): void
    {
        $mapping = (string) file_get_contents(self::ADMIN . '/acl/index.js');
        preg_match_all('/key: \'(pcp_[a-z_]+)\'/', $mapping, $registered);
        $keys = $registered[1];
        $used = [];

        foreach ((new Finder())->files()->in(self::ADMIN)->name([ '*.js', '*.twig' ])->notPath('acl') as $file) {
            preg_match_all('/\b(pcp_[a-z_]+)\.(?:viewer|editor|creator|deleter)\b/', $file->getContents(), $matches);
            $used = [ ...$used, ...$matches[1] ];
        }

        self::assertNotSame([], $keys);
        self::assertSame([], array_diff($used, $keys), 'The administration checks roles that are not registered.');

        foreach ([ 'de-DE', 'en-GB' ] as $locale) {
            /** @var array{'sw-privileges': array{permissions: array<string, array{label: string}>}} $snippets */
            $snippets = json_decode((string) file_get_contents(self::ADMIN . '/snippet/' . $locale . '.json'), true, flags: \JSON_THROW_ON_ERROR);

            foreach ($keys as $key) {
                self::assertArrayHasKey($key, $snippets['sw-privileges']['permissions'], sprintf('Label of "%s" is missing in %s.', $key, $locale));
            }
        }
    }
}
