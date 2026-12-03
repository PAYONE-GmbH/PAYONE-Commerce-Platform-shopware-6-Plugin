<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Provider\ApplePay\PaymentMethod;

use PayoneCommercePlatform\Shopware6\PaymentMethod\AbstractPcpPaymentMethod;
use PayoneCommercePlatform\Shopware6\Provider\ApplePay\PaymentHandler\ApplePayPaymentHandler;
use PayoneCommercePlatform\Shopware6\Provider\ApplePay\Struct\ApplePayExtraConfig;

final class ApplePayPaymentMethod extends AbstractPcpPaymentMethod
{
    final public const UUID = '9286b2edca85cf10f787b94e0a791c59';

    final public const TECHNICAL_NAME = 'pcp_apple_pay';

    public function __construct()
    {
        parent::__construct(
            ApplePayPaymentHandler::class,
            [
                'de-DE' => [
                    'name'        => 'PAYONE Apple Pay',
                    'description' => 'Zahle sicher und bequem mit Apple Pay',
                ],
                'en-GB' => [
                    'name'        => 'PAYONE Apple Pay',
                    'description' => 'Pay securely and conveniently with Apple Pay',
                ],
            ],
            300,
            [
                'merchantIdentifier' => '',
                'displayName'        => '',
                'domainName'         => '',
                'supportedNetworks'  => [ 'visa', 'masterCard', 'girocard' ],
                'domainAssociation'  => '',
            ],
            ApplePayExtraConfig::class,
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
