<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Provider\Wero\PaymentMethod;

use PayoneCommercePlatform\Shopware6\PaymentMethod\AbstractPcpPaymentMethod;
use PayoneCommercePlatform\Shopware6\Provider\Wero\PaymentHandler\WeroPaymentHandler;
use PayoneCommercePlatform\Shopware6\Provider\Wero\Struct\WeroExtraConfig;

final class WeroPaymentMethod extends AbstractPcpPaymentMethod
{
    final public const UUID = '0c56900fcc0fbf7fe1c4154958960012';

    final public const TECHNICAL_NAME = 'pcp_wero';

    public function __construct()
    {
        parent::__construct(
            WeroPaymentHandler::class,
            [
                'de-DE' => [
                    'name'        => 'PAYONE Wero',
                    'description' => 'Zahle sicher und geschützt mit Wero',
                ],
                'en-GB' => [
                    'name'        => 'PAYONE Wero',
                    'description' => 'Pay save and secured with Wero',
                ],
            ],
            900,
            [
                'captureTrigger'   => 'shipping',
                'allowedCountries' => WeroExtraConfig::DEFAULT_ALLOWED_COUNTRIES,
            ],
            WeroExtraConfig::class,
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
