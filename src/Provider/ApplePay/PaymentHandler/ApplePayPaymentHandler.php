<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Provider\ApplePay\PaymentHandler;

use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\PaymentMethod\ApplePayTokenDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\PaymentMethod\MobilePaymentMethodDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\PaymentMethod\PaymentMethodDto;
use PayoneCommercePlatform\Shopware6\Integration\Payment\AbstractPcpPaymentHandler;
use PayoneCommercePlatform\Shopware6\Integration\Payment\PaymentHandlerServices;
use PayoneCommercePlatform\Shopware6\Integration\Payment\PaymentInputException;
use PayoneCommercePlatform\Shopware6\Integration\Payment\PaymentInputValidator;
use PayoneCommercePlatform\Shopware6\Integration\Payment\PaymentMethodContext;
use PayoneCommercePlatform\Shopware6\Integration\Serialization\JsonSerializer;
use PayoneCommercePlatform\Shopware6\Provider\ApplePay\Struct\ApplePayExtraConfig;
use PayoneCommercePlatform\Shopware6\Provider\ApplePay\Struct\AppleWalletToken;
use PayoneCommercePlatform\Shopware6\Struct\PaymentProfileConfigStruct;
use Symfony\Component\Routing\RouterInterface;

final class ApplePayPaymentHandler extends AbstractPcpPaymentHandler
{
    public const PAYMENT_PRODUCT_ID = 302;

    private const NETWORKS = [
        'visa',
        'mastercard',
        'amex',
        'girocard',
        'discover',
        'jcb',
    ];

    public function __construct(
        PaymentHandlerServices $services,
        private readonly PaymentInputValidator $inputValidator,
        private readonly JsonSerializer $json,
        private readonly RouterInterface $router,
    ) {
        parent::__construct($services);
    }

    #[\Override]
    public function validateInput(array $input, PaymentProfileConfigStruct $profile): void
    {
        $this->token($input, $profile->requireExtraConfig(ApplePayExtraConfig::class));
    }

    #[\Override]
    public function buildPaymentMethod(PaymentMethodContext $context): PaymentMethodDto
    {
        $config  = $context->extraConfig(ApplePayExtraConfig::class);
        $token   = $this->token($context->input, $config);
        $network = strtoupper($this->network($context->input));

        return new MobilePaymentMethodDto(
            self::PAYMENT_PRODUCT_ID,
            $context->authorizationMode(),
            $token->data,
            $token->header->publicKeyHash,
            $token->header->ephemeralPublicKey,
            $context->customerDevice(),
            returnUrl: $context->returnUrl,
            applePayToken: new ApplePayTokenDto(
                // Apple sends "EC_v1", but the PAYONE API only accepts the enum value "EC_V1".
                strtoupper($token->version),
                $token->signature,
                $token->header->transactionId,
                $token->header->applicationData,
                // The merchant's own certificate; PAYONE does not offer mass enablement.
                'MERCHANT_CERTIFICATE',
                $network,
            ),
        );
    }

    #[\Override]
    public function storefrontOptions(PaymentProfileConfigStruct $profile): array
    {
        $config = $profile->requireExtraConfig(ApplePayExtraConfig::class);

        return [
            'appleMerchantUrl' => $this->router->generate('frontend.pcp.apple_merchant'),
            'extra'            => [
                'merchantIdentifier' => $config->merchantIdentifier,
                'displayName'        => $config->displayName,
                'supportedNetworks'  => $config->supportedNetworks,
            ],
        ];
    }

    #[\Override]
    public function storefrontSubmitTemplate(): string
    {
        return '@PayoneCommercePlatform/storefront/component/payment/provider/apple-pay/button.html.twig';
    }

    #[\Override]
    protected function inputFields(): array
    {
        return [ 'walletToken', 'walletNetwork' ];
    }

    /** @param array<string, string> $input */
    private function token(array $input, ApplePayExtraConfig $config): AppleWalletToken
    {
        $rawToken = $this->inputValidator->required($input, 'walletToken', 32768);
        $token    = $this->json->deserialize($rawToken, AppleWalletToken::class, 12);

        if ('EC_v1' !== $token->version) {
            throw new PaymentInputException('Incomplete Apple Pay header.');
        }

        foreach ([
            $token->data,
            $token->signature,
            $token->header->ephemeralPublicKey,
            $token->header->publicKeyHash,
        ] as $encoded) {
            if ('' === $encoded || false === base64_decode($encoded, true)) {
                throw new PaymentInputException('Invalid Apple Pay token encoding.');
            }
        }

        if (!preg_match('/^[a-f0-9]{64}\z/i', $token->header->transactionId)) {
            throw new PaymentInputException('Invalid Apple Pay transaction identifier.');
        }

        $network = $this->network($input);

        if (!in_array($network, self::NETWORKS, true)) {
            throw new PaymentInputException('Invalid Apple Pay network.');
        }

        if (!in_array($network, array_map('strtolower', $config->supportedNetworks), true)) {
            throw new \InvalidArgumentException('Apple Pay network is not enabled.');
        }

        return $token;
    }

    /** @param array<string, string> $input */
    private function network(array $input): string
    {
        return strtolower(preg_replace('/[^a-z]/i', '', $input['walletNetwork'] ?? '') ?? '');
    }
}
