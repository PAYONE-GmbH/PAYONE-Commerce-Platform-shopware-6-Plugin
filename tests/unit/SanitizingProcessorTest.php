<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Tests\Unit;

use Monolog\Handler\TestHandler;
use Monolog\Logger;
use PayoneCommercePlatform\Shopware6\Integration\Security\SensitiveDataSanitizer;
use PayoneCommercePlatform\Shopware6\Monolog\SanitizingProcessor;
use PHPUnit\Framework\TestCase;

final class SanitizingProcessorTest extends TestCase
{
    public function testEveryHandlerOfTheChannelGetsSanitizedData(): void
    {
        // Stands in for the core's file handler, which sits next to the plugin's database handler.
        $file   = new TestHandler();
        $logger = new Logger('payone_commerce_platform', [ $file ], [ new SanitizingProcessor(new SensitiveDataSanitizer()) ]);

        $logger->error(
            'PAYONE payment failed for DE89370400440532013000.',
            [
                'exception_message' => 'IBAN DE89370400440532013000 of customer@example.com is invalid',
                'iban'              => 'DE89370400440532013000',
                'order_id'          => '0199a4ae5faa71058d06e159ba19f01c',
                'exception'         => new \RuntimeException('customer@example.com'),
            ],
        );

        $record  = $file->getRecords()[0];
        $written = json_encode([ $record->message, $record->context ], \JSON_THROW_ON_ERROR);
        self::assertStringNotContainsString('DE89370400440532013000', $written);
        self::assertStringNotContainsString('customer@example.com', $written);
        self::assertSame('0199a4ae5faa71058d06e159ba19f01c', $record->context['order_id']);
    }
}
