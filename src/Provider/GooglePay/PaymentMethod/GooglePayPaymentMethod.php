<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Provider\GooglePay\PaymentMethod;

use PayoneCommercePlatform\Shopware6\PaymentMethod\AbstractPcpPaymentMethod;
use PayoneCommercePlatform\Shopware6\Provider\GooglePay\PaymentHandler\GooglePayPaymentHandler;
use PayoneCommercePlatform\Shopware6\Provider\GooglePay\Struct\GooglePayExtraConfig;

final class GooglePayPaymentMethod extends AbstractPcpPaymentMethod
{
    final public const UUID = '97c53b2be9f3469186987ba2a85fee24';

    final public const TECHNICAL_NAME = 'pcp_google_pay';

    public function __construct()
    {
        parent::__construct(
            GooglePayPaymentHandler::class,
            [
                'de-DE' => [
                    'name'        => 'PAYONE Google Pay',
                    'description' => 'Zahle sicher und geschützt mit Google Pay',
                ],
                'en-GB' => [
                    'name'        => 'PAYONE Google Pay',
                    'description' => 'Pay save and secured with Google Pay',
                ],
            ],
            200,
            [
                'merchantId'   => '',
                'merchantName' => '',
                'buttonColor'  => 'default',
                'buttonType'   => 'pay',
            ],
            GooglePayExtraConfig::class,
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
