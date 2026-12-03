<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Service;

use PayoneCommercePlatform\Shopware6\Core\Payone\Contract\ApiCredentialsProviderInterface;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\ApiCredentialsDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Enum\Environment;
use PayoneCommercePlatform\Shopware6\Core\Payone\Exception\PayoneConfigurationException;

final readonly class PayoneApiCredentialsProvider implements ApiCredentialsProviderInterface
{
    public function __construct(
        private PluginConfigFactory $pluginConfigFactory,
    ) {
    }

    #[\Override]
    public function get(string|null $salesChannelId = null): ApiCredentialsDto
    {
        $pluginConfig = $this->pluginConfigFactory->create($salesChannelId);
        $environment  = Environment::tryFrom($pluginConfig->getEnvironment());

        if (null === $environment) {
            throw new PayoneConfigurationException(\sprintf(
                'Unsupported PAYONE environment "%s".',
                $pluginConfig->getEnvironment(),
            ));
        }

        if (Environment::Test === $environment) {
            return new ApiCredentialsDto(
                $pluginConfig->getTestApiKey(),
                $pluginConfig->getTestApiSecret(),
                $environment,
            );
        }

        return new ApiCredentialsDto(
            $pluginConfig->getApiKey(),
            $pluginConfig->getApiSecret(),
            $environment,
        );
    }
}
