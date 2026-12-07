<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Provider\Payone\PaymentMethod;

use PayoneCommercePlatform\Shopware6\PaymentMethod\AbstractPcpPaymentMethod;
use PayoneCommercePlatform\Shopware6\Provider\Payone\PaymentHandler\PayoneSecuredInvoicePaymentHandler;
use PayoneCommercePlatform\Shopware6\Provider\Payone\Struct\BnplExtraConfig;

final class PayoneSecuredInvoicePaymentMethod extends AbstractPcpPaymentMethod
{
    final public const UUID = 'f7c55c5a2cc249f1b6690cc011f619af';

    final public const TECHNICAL_NAME = 'pcp_secured_invoice';

    public function __construct()
    {
        parent::__construct(
            PayoneSecuredInvoicePaymentHandler::class,
            [
                'de-DE' => [
                    'name'        => 'PAYONE Gesicherter Rechnungskauf',
                    'description' => 'Zahle mit dem gesicherten Rechnungskauf',
                ],
                'en-GB' => [
                    'name'        => 'PAYONE Secured Invoice',
                    'description' => 'Pay with secured open invoice',
                ],
            ],
            600,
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
