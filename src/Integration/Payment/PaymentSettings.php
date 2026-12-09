<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Integration\Payment;

use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\ApiCredentialsDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Enum\Environment;
use PayoneCommercePlatform\Shopware6\Core\Payone\Exception\PayoneConfigurationException;
use PayoneCommercePlatform\Shopware6\Service\PaymentProfileResolver;
use PayoneCommercePlatform\Shopware6\Service\PluginConfigFactory;
use PayoneCommercePlatform\Shopware6\Struct\PaymentProfileConfigStruct;
use Shopware\Core\Framework\Context;
use Shopware\Core\System\SystemConfig\SystemConfigService;

final readonly class PaymentSettings
{
    public function __construct(
        private PaymentProfileResolver $profiles,
        private PluginConfigFactory $config,
        private SystemConfigService $systemConfig,
    ) {
    }

    public function profile(
        string $methodId,
        string $channelId,
        Context $context,
        bool $requireActive = true,
    ): PaymentProfileConfigStruct {
        $profile = $this->profiles->resolveEffectiveConfig(
            $methodId,
            $channelId,
            $context,
        );

        if (!$profile
            || $requireActive && (!$profile->isActive() || !$this->config->create($channelId)->isActive())) {
            throw new PayoneConfigurationException('PAYONE payment profile is not active.');
        }

        return $profile;
    }

    public function environment(string $channelId): Environment
    {
        $value = $this->config->create($channelId)->getEnvironment();

        return Environment::tryFrom($value) ?? throw new PayoneConfigurationException('Invalid PAYONE environment in plugin configuration.');
    }

    public function credentials(PaymentProfileConfigStruct $profile, Environment $environment): ApiCredentialsDto
    {
        $key    = Environment::Test === $environment ? $profile->getTestApiKey() : $profile->getApiKey();
        $secret = Environment::Test === $environment ? $profile->getTestApiSecret() : $profile->getApiSecret();

        if ('' === trim($profile->getMerchantId()) || '' === trim($key) || '' === trim($secret)) {
            throw new PayoneConfigurationException('PAYONE credentials are incomplete.');
        }

        return new ApiCredentialsDto(
            $key,
            $secret,
            $environment,
        );
    }

    /**
     * Lifetime of Shopware's payment token, i.e. how long a customer can return to finalize the payment.
     * Mirrors Shopware's PaymentProcessor: the setting is in minutes, unset means 1800 seconds.
     */
    public function returnWindow(string $channelId): int
    {
        $minutes = $this->systemConfig->get('core.cart.paymentFinalizeTransactionTime', $channelId);

        return is_numeric($minutes) ? (int) $minutes * 60 : 1800;
    }

    /**
     * Prefix for merchant references from the order number, or null if the order number is not used
     * (default: sw-<transaction id>). See {@see MerchantReference}.
     */
    public function merchantReferencePrefix(string $channelId): string|null
    {
        if (true !== $this->value('orderNumberAsMerchantReference', $channelId)) {
            return null;
        }
        // General prefix, then the additional prefix of the sales channel, e.g. "SHOP1-" . "DE-" . "10001".
        $prefix = '';

        foreach ([ 'merchantReferencePrefix', 'merchantReferenceSalesChannelPrefix' ] as $key) {
            $prefix .= self::trimmed($this->value($key, $channelId));
        }

        return $prefix;
    }

    public function value(string $key, string $channelId): mixed
    {
        return $this->systemConfig->get(PluginConfigFactory::CONFIG_DOMAIN . '.' . $key, $channelId);
    }

    private static function trimmed(mixed $value): string
    {
        return is_string($value) ? trim($value) : '';
    }
}
