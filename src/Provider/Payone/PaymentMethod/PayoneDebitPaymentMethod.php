<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Provider\Payone\PaymentMethod;

use PayoneCommercePlatform\Shopware6\PaymentMethod\AbstractPcpPaymentMethod;
use PayoneCommercePlatform\Shopware6\Provider\Payone\PaymentHandler\PayoneDebitPaymentHandler;
use PayoneCommercePlatform\Shopware6\Provider\Payone\Struct\DebitExtraConfig;

final class PayoneDebitPaymentMethod extends AbstractPcpPaymentMethod
{
    final public const UUID = '5da4aaddc4a342c693417f3ce642d076';

    final public const TECHNICAL_NAME = 'pcp_debit';

    public function __construct()
    {
        parent::__construct(
            PayoneDebitPaymentHandler::class,
            [
                'de-DE' => [
                    'name'        => 'PAYONE Lastschrift',
                    'description' => 'Wir ziehen den Betrag bequem und automatisch von Ihrem Bankkonto ein.',
                ],
                'en-GB' => [
                    'name'        => 'PAYONE Direct Debit',
                    'description' => 'We\'ll automatically debit the amount from your bank account.',
                ],
            ],
            400,
            [
                'creditorId' => '',
            ],
            DebitExtraConfig::class,
            afterOrderEnabled: true,
        );
    }

    #[\Override]
    public static function getId(): string
    {
        return self::UUID;
    }

    #[\Override]
    public static function getTechnicalName(): string
    {
        return self::TECHNICAL_NAME;
    }
}
