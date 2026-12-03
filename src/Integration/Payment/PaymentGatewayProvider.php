<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Integration\Payment;

use PayoneCommercePlatform\Shopware6\Core\Payone\Contract\PayoneGatewayFactoryInterface;
use PayoneCommercePlatform\Shopware6\Core\Payone\Enum\Environment;
use PayoneCommercePlatform\Shopware6\Integration\Persistence\TransactionStore;
use Shopware\Core\Framework\Context;

/**
 * @psalm-import-type TransactionRecord from TransactionStore
 */
final readonly class PaymentGatewayProvider
{
    public function __construct(
        private PaymentSettings $settings,
        private PayoneGatewayFactoryInterface $gateways,
    ) {
    }

    /** @param TransactionRecord $record */
    public function forTransaction(array $record, Context $context): PayoneGatewayFactoryInterface
    {
        $profile = $this->settings->profile(
            $record['payment_method_id'],
            $record['sales_channel_id'],
            $context,
            false,
        );

        if ($profile->getMerchantId() !== $record['merchant_id']) {
            throw new \RuntimeException('Original PAYONE merchant must be retained for existing transactions.');
        }

        return $this->gateways->forCredentials(
            $this->settings->credentials($profile, Environment::from($record['environment'])),
        );
    }

    /**
     * @param TransactionRecord $record
     * @return array<string, string>
     */
    public function logContext(array $record): array
    {
        return [
            'order_id'          => $record['order_id'],
            'payment_method_id' => $record['payment_method_id'],
            'sales_channel_id'  => $record['sales_channel_id'],
            'environment'       => $record['environment'],
        ];
    }
}
