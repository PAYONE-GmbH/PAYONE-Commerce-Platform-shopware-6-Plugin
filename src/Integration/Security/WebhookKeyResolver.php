<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Integration\Security;

use Doctrine\DBAL\Connection;
use PayoneCommercePlatform\Shopware6\Integration\Serialization\ArrayData;
use PayoneCommercePlatform\Shopware6\Service\PluginConfigFactory;
use Shopware\Core\Framework\Uuid\Uuid;

/** @psalm-type Candidate = array{secret: string, merchant: string, environment: 'live'|'test'} */
final readonly class WebhookKeyResolver
{
    public function __construct(
        private Connection $connection,
        private PluginConfigFactory $config,
    ) {
    }

    /** @return list<Candidate> */
    public function candidates(string $keyId): array
    {
        if (strlen($keyId) > 200 || '' === $keyId) {
            return [];
        }
        $result   = [];
        $channels = $this->connection->fetchFirstColumn(
            "SELECT DISTINCT sales_channel_id FROM system_config WHERE configuration_key IN ('PayoneCommercePlatform.config.apiKey', 'PayoneCommercePlatform.config.testApiKey') AND JSON_UNQUOTE(JSON_EXTRACT(configuration_value, '\$._value')) = :key",
            [ 'key' => $keyId ],
        );

        /** @var mixed $channel */
        foreach ($channels as $channel) {
            if (null !== $channel && !is_string($channel)) {
                throw new \UnexpectedValueException('Invalid sales channel column.');
            }
            $config = $this->config->create(null !== $channel ? Uuid::fromBytesToHex($channel) : null);

            foreach ([
                'live' => [ $config->getApiKey(), $config->getApiSecret() ],
                'test' => [ $config->getTestApiKey(), $config->getTestApiSecret() ],
            ] as $environment => [ $key, $secret ]) {
                if ($key === $keyId && '' !== $secret) {
                    $result[] = [
                        'secret'      => $secret,
                        'merchant'    => $config->getMerchantId(),
                        'environment' => $environment,
                    ];
                }
            }
        }
        // A profile inheriting the key can only match if the key is configured in the plugin configuration, so
        // unknown key IDs (anyone can send them) do not load every inheriting profile.
        $inherit  = [] === $channels ? '' : " OR api_key = 'inherit' OR test_api_key = 'inherit'";
        $profiles = $this->connection->fetchAllAssociative(
            'SELECT sales_channel_id, merchant_id, api_key, api_secret, test_api_key, test_api_secret FROM payone_commerce_platform_payment_profile WHERE api_key = :key OR test_api_key = :key' . $inherit,
            [ 'key' => $keyId ],
        );
        $configs = [];

        foreach ($profiles as $profile) {
            $channelBytes = ArrayData::nullableString($profile, 'sales_channel_id');
            $channel      = null === $channelBytes ? null : Uuid::fromBytesToHex($channelBytes);
            $config       = $configs[$channel ?? 'global'] ??= $this->config->create($channel);
            $merchant     = ArrayData::string($profile, 'merchant_id');
            $merchant     = 'inherit' === $merchant ? $config->getMerchantId() : $merchant;

            foreach ([
                'live' => [
                    'api_key',
                    'api_secret',
                    $config->getApiKey(),
                    $config->getApiSecret(),
                ],
                'test' => [
                    'test_api_key',
                    'test_api_secret',
                    $config->getTestApiKey(),
                    $config->getTestApiSecret(),
                ],
            ] as $environment => [
                $keyField,
                $secretField,
                $baseKey,
                $baseSecret,
            ]) {
                $key    = ArrayData::nullableString($profile, $keyField) ?? '';
                $key    = 'inherit' === $key ? $baseKey : $key;
                $secret = ArrayData::nullableString($profile, $secretField) ?? '';
                $secret = 'inherit' === $secret ? $baseSecret : $secret;

                if ($key === $keyId && '' !== $secret) {
                    $result[] = [
                        'secret'      => $secret,
                        'merchant'    => $merchant,
                        'environment' => $environment,
                    ];
                }
            }
        }

        return $result;
    }
}
