<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Tests\Unit;

use GuzzleHttp\Psr7\Response;
use PayoneCommercePlatform\Sdk\ApiClient\BaseApiClient;
use PayoneCommercePlatform\Sdk\Models\FinancingPaymentMethodSpecificInput;
use PayoneCommercePlatform\Shopware6\Core\Payone\Adapter\Sdk\SdkResponseCompatibility;
use PHPUnit\Framework\TestCase;

final class SdkResponseCompatibilityTest extends TestCase
{
    /** As PAYONE answered a secured invoice on 2026-11-06 (shortened). */
    private const SECURED_INVOICE = '{"paymentExecution":{"paymentExecutionId":"4ea145b0","financingPaymentMethodSpecificInput":'
        . '{"paymentProductId":3390,"requiresApproval":true,"paymentProduct3392SpecificInput":{}}},"merchantParameters":{}}';

    public static function setUpBeforeClass(): void
    {
        BaseApiClient::init();
    }

    public function testTheSdkCanReadASecuredInvoiceAfterCleaning(): void
    {
        $raw = json_decode(self::SECURED_INVOICE, true)['paymentExecution']['financingPaymentMethodSpecificInput'];

        try {
            BaseApiClient::deserializeJson(json_encode($raw, JSON_THROW_ON_ERROR), FinancingPaymentMethodSpecificInput::class);
            self::fail('The SDK accepts an empty paymentProduct3392SpecificInput now, the workaround can go.');
        } catch (\Throwable $error) {
            self::assertStringContainsString('bankAccountInformation', $error->getMessage());
        }

        $cleaned = (string) SdkResponseCompatibility::clean(new Response(201, [], self::SECURED_INVOICE))->getBody();
        $input   = json_encode(json_decode($cleaned, false)->paymentExecution->financingPaymentMethodSpecificInput, JSON_THROW_ON_ERROR);
        $model   = BaseApiClient::deserializeJson($input, FinancingPaymentMethodSpecificInput::class);

        self::assertSame(3390, $model->getPaymentProductId());
        // Other empty objects are kept as they are.
        self::assertStringContainsString('"merchantParameters":{}', $cleaned);
    }

    public function testFilledBankDataAndOtherResponsesStayUntouched(): void
    {
        $filled = '{"paymentProduct3392SpecificInput":{"bankAccountInformation":{"iban":"DE89370400440532013000"}}}';
        $other  = '{"checkoutId":"abc","amount":12.50}';

        self::assertSame($filled, (string) SdkResponseCompatibility::clean(new Response(200, [], $filled))->getBody());
        self::assertSame($other, (string) SdkResponseCompatibility::clean(new Response(200, [], $other))->getBody());
    }
}
