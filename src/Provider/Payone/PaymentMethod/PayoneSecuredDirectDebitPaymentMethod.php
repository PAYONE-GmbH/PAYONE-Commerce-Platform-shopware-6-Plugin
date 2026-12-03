<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Provider\Payone\PaymentMethod;

use PayoneCommercePlatform\Shopware6\PaymentMethod\AbstractPcpPaymentMethod;
use PayoneCommercePlatform\Shopware6\Provider\Payone\PaymentHandler\PayoneSecuredDirectDebitPaymentHandler;
use PayoneCommercePlatform\Shopware6\Provider\Payone\Struct\BnplExtraConfig;

final class PayoneSecuredDirectDebitPaymentMethod extends AbstractPcpPaymentMethod
{
    final public const UUID = '67571e0c89354910bade1db59f0b96de';

    final public const TECHNICAL_NAME = 'pcp_secured_direct_debit';

    public function __construct()
    {
        parent::__construct(
            PayoneSecuredDirectDebitPaymentHandler::class,
            [
                'de-DE' => [
                    'name'        => 'PAYONE Gesicherte Lastschrift',
                    'description' => 'Zahle mit der gesicherten Lastschrift',
                ],
                'en-GB' => [
                    'name'        => 'PAYONE Secured Direct Debit',
                    'description' => 'Pay with secured direct debit',
                ],
            ],
            500,
            [
                'paylaPartnerId'  => '',
                'paylaMerchantId' => '',
                'bnplTermsUrl'    => '',
                'bnplPrivacyUrl'  => '',
            ],
            BnplExtraConfig::class,
            pausable: true,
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
