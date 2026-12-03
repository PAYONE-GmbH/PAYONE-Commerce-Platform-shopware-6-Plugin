<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Provider\ApplePay;

use PayoneCommercePlatform\Shopware6\Integration\Serialization\JsonSerializer;
use PayoneCommercePlatform\Shopware6\Provider\ApplePay\Struct\ApplePayExtraConfig;
use PayoneCommercePlatform\Shopware6\Service\PaymentProfileResolver;
use Shopware\Core\Framework\Context;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final readonly class AppleMerchantValidator
{
    private const DOMAIN_PATTERN = '/^(?:[a-z0-9](?:[a-z0-9-]*[a-z0-9])?\.)+[a-z]{2,}\z/i';

    public function __construct(
        private PaymentProfileResolver $profiles,
        private ApplePayCertificateStore $certificates,
        private HttpClientInterface $httpClient,
        private JsonSerializer $json,
    ) {
    }

    /** @return array<array-key, mixed> */
    public function validate(string $url, SalesChannelContext $context): array
    {
        if (!self::allowedUrl($url)) {
            throw new \InvalidArgumentException('Invalid Apple merchant validation URL.');
        }
        $profile = $this->profiles->resolveProfile(
            $context->getPaymentMethod()->getId(),
            $context->getSalesChannelId(),
            $context->getContext(),
        );
        $config = null === $profile ? null : $this->config(
            $context->getPaymentMethod()->getId(),
            $context->getSalesChannelId(),
            $context->getContext(),
        );

        if (null === $profile || null === $config || !$this->isConfigured($config, $profile->getId())) {
            throw new \InvalidArgumentException('Apple Pay merchant configuration is incomplete.');
        }

        // The request goes out lazily, so the whole exchange has to happen while the local files exist.
        return $this->certificates->withLocalFiles(
            $profile->getId(),
            fn (string $certificate, string $privateKey): array => $this->startSession(
                $url,
                $config,
                $certificate,
                $privateKey,
            ),
        );
    }

    /**
     * Whether validate() can start a session with this configuration, i.e. with the merchant's own certificate.
     * PAYONE does not offer Apple Pay mass enablement.
     */
    public function isConfigured(ApplePayExtraConfig $config, string $profileId): bool
    {
        return '' !== $config->merchantIdentifier
            && '' !== $config->displayName
            && preg_match(self::DOMAIN_PATTERN, $config->domainName)
            && $this->certificates->isUsable($profileId);
    }

    public static function allowedUrl(string $url): bool
    {
        $parts = parse_url($url);

        return is_array($parts) && 'https' === ($parts['scheme'] ?? '')
            && in_array(
                $parts['host'] ?? '',
                // Apple's merchant validation hosts ("Setting up your server"), the cn- ones for the China region.
                [
                    'apple-pay-gateway.apple.com',
                    'apple-pay-gateway-cert.apple.com',
                    'cn-apple-pay-gateway.apple.com',
                    'cn-apple-pay-gateway-cert.apple.com',
                ],
                true,
            )
            && (!isset($parts['port']) || 443 === $parts['port'])
            && !isset($parts['user'])
            && !isset($parts['pass'])
            && !isset($parts['query'])
            && !isset($parts['fragment'])
            && '/paymentservices/startSession' === ($parts['path'] ?? '')
            && !preg_match('/[\x00-\x20\x7f]/', $url)
            // parse_url() tolerates junk after the port; only the exact form Apple sends is accepted.
            && $url === 'https://' . ($parts['host'] ?? '') . (isset($parts['port']) ? ':443' : '') . '/paymentservices/startSession';
    }

    private function config(string $paymentMethodId, string $salesChannelId, Context $context): ApplePayExtraConfig|null
    {
        $config = $this->profiles->resolveEffectiveConfig($paymentMethodId, $salesChannelId, $context)?->getExtraConfig();

        return $config instanceof ApplePayExtraConfig ? $config : null;
    }

    /** @return array<array-key, mixed> */
    private function startSession(string $url, ApplePayExtraConfig $config, string $certificate, string $privateKey): array
    {
        $response = $this->httpClient->request(
            'POST',
            $url,
            [
                'local_cert'    => $certificate,
                'local_pk'      => $privateKey,
                'timeout'       => 5.0,
                'max_duration'  => 15.0,
                'max_redirects' => 0,
                'verify_peer'   => true,
                'verify_host'   => true,
                'buffer'        => false,
                'headers'       => [ 'Content-Type' => 'application/json', 'Accept' => 'application/json' ],
                'body'          => $this->json->encode(
                    [
                        'merchantIdentifier' => $config->merchantIdentifier,
                        'displayName'        => $config->displayName,
                        'initiative'         => 'web',
                        'initiativeContext'  => $config->domainName,
                    ],
                ),
            ],
        );
        $body = '';

        try {
            if (200 !== $response->getStatusCode()) {
                throw new \RuntimeException('Apple merchant validation failed.');
            }

            foreach ($this->httpClient->stream($response) as $chunk) {
                $body .= $chunk->getContent();

                if (strlen($body) > 65536) {
                    throw new \RuntimeException('Apple response too large.');
                }
            }
        } catch (\Throwable $error) {
            $response->cancel();

            throw $error;
        }

        return $this->json->decodeArray($body, 16);
    }
}
