<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Tests\Unit;

use Doctrine\DBAL\Connection;
use PayoneCommercePlatform\Shopware6\Controller\WebhookOverviewController;
use PayoneCommercePlatform\Shopware6\Integration\Webhook\WebhookProcessor;
use PayoneCommercePlatform\Shopware6\Service\PluginConfigFactory;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Component\HttpFoundation\RequestStack;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

class WebhookOverviewControllerTest extends TestCase
{
    public function testRouteIsGuardedByTheLogViewerPrivilege(): void
    {
        $route = (new \ReflectionMethod(WebhookOverviewController::class, 'list'))
            ->getAttributes(Route::class)[0]->newInstance();

        self::assertSame([ 'payone_commerce_platform_log:read' ], $route->getDefaults()['_acl']);
        self::assertSame([ 'GET' ], $route->getMethods());
        // Unlike the webhook endpoint itself, the overview needs an administration login.
        self::assertArrayNotHasKey('auth_required', $route->getDefaults());
    }

    public function testListsEventsWithPagingFilterAndLastRejection(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->method('fetchOne')->willReturnCallback(
            static function (string $sql, array $params) {
                if (str_contains($sql, 'COUNT(*)')) {
                    self::assertSame([ 'test' ], $params['environments']);

                    return '27';
                }
                self::assertSame(WebhookProcessor::REJECTION_MESSAGE, $params['message']);

                return '2026-12-08 10:00:00.000';
            },
        );
        $connection->expects(self::once())->method('fetchAllAssociative')->willReturnCallback(
            static function (string $sql, array $params): array {
                self::assertStringContainsString('LIMIT 10 OFFSET 20', $sql);
                self::assertSame([ 'test' ], $params['environments']);

                return [ [
                    'event_id'    => 'evt-1',
                    'type'        => 'payment.captured',
                    'merchant_id' => 'M1',
                    'environment' => 'test',
                    'created_at'  => '2026-12-09 08:30:15.123',
                ] ];
            },
        );

        $response = (new WebhookOverviewController($connection, $this->configFactory()))->list(
            new Request([ 'page' => '3', 'limit' => '10', 'environment' => 'test' ]),
        );
        $data = json_decode((string) $response->getContent(), true);

        self::assertSame(27, $data['total']);
        self::assertSame(30, $data['retentionDays']);
        self::assertSame('2026-12-08T10:00:00.000+00:00', $data['lastRejection']);
        self::assertSame([ [
            'eventId'     => 'evt-1',
            'type'        => 'payment.captured',
            'merchantId'  => 'M1',
            'environment' => 'test',
            'receivedAt'  => '2026-12-09T08:30:15.123+00:00',
        ] ], $data['items']);
    }

    public function testClampsTheLimitAndIgnoresUnknownEnvironments(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->method('fetchOne')->willReturnCallback(
            static function (string $sql, array $params) {
                if (str_contains($sql, 'COUNT(*)')) {
                    self::assertSame([ 'live', 'test' ], $params['environments']);

                    return '0';
                }

                return null;
            },
        );
        $connection->method('fetchAllAssociative')->willReturnCallback(
            static function (string $sql): array {
                self::assertStringContainsString('LIMIT 100 OFFSET 0', $sql);

                return [];
            },
        );

        $response = (new WebhookOverviewController($connection, $this->configFactory()))->list(
            new Request([ 'page' => '-4', 'limit' => '5000', 'environment' => "live' OR 1=1" ]),
        );
        $data = json_decode((string) $response->getContent(), true);

        self::assertSame(0, $data['total']);
        self::assertNull($data['lastRejection']);
        self::assertSame([], $data['items']);
    }

    public function testFiltersByTheMerchantTheProfileInheritsFromThePluginConfiguration(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->method('fetchAssociative')->willReturn([ 'merchant_id' => 'inherit', 'sales_channel_id' => null ]);
        $connection->method('fetchOne')->willReturnCallback(
            static function (string $sql, array $params) {
                if (str_contains($sql, 'COUNT(*)')) {
                    self::assertStringContainsString('AND merchant_id = :merchant', $sql);
                    self::assertSame('CONFIG-MERCHANT', $params['merchant']);

                    return '1';
                }

                return false;
            },
        );
        $connection->method('fetchAllAssociative')->willReturnCallback(
            static function (string $sql, array $params): array {
                self::assertStringContainsString('AND merchant_id = :merchant', $sql);
                self::assertSame('CONFIG-MERCHANT', $params['merchant']);

                return [];
            },
        );

        $response = (new WebhookOverviewController($connection, $this->configFactory('CONFIG-MERCHANT')))->list(
            new Request([ 'profileId' => Uuid::randomHex() ]),
        );

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(1, json_decode((string) $response->getContent(), true)['total']);
    }

    public function testUnknownProfileIsNotFound(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->method('fetchAssociative')->willReturn(false);
        $connection->expects(self::never())->method('fetchAllAssociative');

        $controller = new WebhookOverviewController($connection, $this->configFactory());

        self::assertSame(404, $controller->list(new Request([ 'profileId' => Uuid::randomHex() ]))->getStatusCode());
        self::assertSame(404, $controller->list(new Request([ 'profileId' => 'no-uuid' ]))->getStatusCode());
    }

    private function configFactory(string $merchantId = ''): PluginConfigFactory
    {
        $systemConfig = $this->createMock(SystemConfigService::class);
        $systemConfig->method('get')->willReturn([ 'merchantId' => $merchantId ]);

        return new PluginConfigFactory($systemConfig, new RequestStack());
    }
}
