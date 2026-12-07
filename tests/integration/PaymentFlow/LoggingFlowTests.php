<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Tests\Integration\PaymentFlow;

use Shopware\Core\Framework\Uuid\Uuid;

trait LoggingFlowTests
{
    public function testDatabaseLogsKeepOperationalIdsAndRemoveSecrets(): void
    {
        $handler = new \PayoneCommercePlatform\Shopware6\Monolog\DatabaseHandler(
            $this->requests,
            $this->db,
            $this->config,
            \PayoneCommercePlatform\Shopware6\Tests\Unit\JsonSerializerFactory::create(),
            new \PayoneCommercePlatform\Shopware6\Integration\Security\SensitiveDataSanitizer(),
        );
        $handler->handle(
            new \Monolog\LogRecord(
                new \DateTimeImmutable(),
                'pcp',
                \Monolog\Level::Info,
                'PAYONE operation checked.',
                [
                    'type'              => 'webhook',
                    'order_id'          => self::ORDER,
                    'payment_method_id' => self::METHOD,
                    'environment'       => 'test',
                    'apiSecret'         => self::SECRET,
                    'iban'              => 'DE89370400440532013000',
                    'walletToken'       => 'do-not-log-wallet',
                    'returnReason'      => 'AC04 Konto erloschen',
                ],
                [ 'password' => 'do-not-log-password' ],
            ),
        );
        $row = $this->db->fetchAssociative('SELECT * FROM payone_commerce_platform_log');
        self::assertSame('webhook', $row['type']);
        self::assertSame(self::ORDER, Uuid::fromBytesToHex($row['order_id']));
        self::assertSame(self::METHOD, Uuid::fromBytesToHex($row['payment_method_id']));
        $json = $row['context'] . $row['extra'];

        foreach ([
            self::SECRET,
            'DE89370400440532013000',
            'do-not-log-wallet',
            'do-not-log-password',
        ] as $secret) {
            self::assertStringNotContainsString($secret, $json);
        }
        self::assertStringContainsString('AC04 Konto erloschen', $json);
    }

    public function testCleanupRemovesOldWebhooksAndLogsEvenWhenThePluginIsSwitchedOff(): void
    {
        foreach ([ 'old' => '-31 days', 'new' => '-1 day' ] as $id => $age) {
            $this->db->insert('payone_commerce_platform_webhook', [
                'event_id'    => $id,
                'merchant_id' => 'merchant-test',
                'environment' => 'test',
                'type'        => 'checkout.paymentCompleted',
                'body_hash'   => str_repeat('0', 64),
                'created_at'  => (new \DateTimeImmutable($age))->format('Y-m-d H:i:s.v'),
            ]);
        }
        $config = $this->createMock(\PayoneCommercePlatform\Shopware6\Struct\PluginConfigStructInterface::class);
        $config->method('isActive')->willReturn(false);
        $config->method('getKeepLogsDays')->willReturn(30);
        $logs = $this->createMock(\Shopware\Core\Framework\DataAbstractionLayer\EntityRepository::class);
        $logs->expects(self::once())->method('searchIds')->willReturn(
            new \Shopware\Core\Framework\DataAbstractionLayer\Search\IdSearchResult(0, [], new \Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria(), \Shopware\Core\Framework\Context::createDefaultContext()),
        );

        (new \PayoneCommercePlatform\Shopware6\ScheduledTask\CleanLogTaskHandler(
            $this->createMock(\Shopware\Core\Framework\DataAbstractionLayer\EntityRepository::class),
            $logs,
            $config,
            new \Psr\Log\NullLogger(),
            $this->db,
        ))->run();

        self::assertSame([ 'new' ], $this->db->fetchFirstColumn('SELECT event_id FROM payone_commerce_platform_webhook'));
    }
}
