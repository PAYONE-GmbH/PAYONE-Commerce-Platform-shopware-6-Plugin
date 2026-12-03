<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Service;

use Doctrine\DBAL\Exception;
use PayoneCommercePlatform\Shopware6\Serializer\Normalizer\PluginConfigDenormalizer;
use PayoneCommercePlatform\Shopware6\Struct\PluginConfigStruct;
use PayoneCommercePlatform\Shopware6\Struct\PluginConfigStructInterface;
use Shopware\Core\PlatformRequest;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Serializer\Exception\ExceptionInterface;
use Symfony\Component\Serializer\Serializer;
use Symfony\Contracts\Service\ResetInterface;

final class PluginConfigFactory implements ResetInterface
{
    public const CONFIG_DOMAIN = 'PayoneCommercePlatform.config';

    private readonly Serializer $serializer;

    private bool|null $withoutDatabase = null;

    /**
     * @var array<string, PluginConfigStructInterface>
     */
    private array $configs = [];

    public function __construct(
        private readonly SystemConfigService $systemConfig,
        private readonly RequestStack $requestStack,
    ) {
        $this->serializer = new Serializer([ new PluginConfigDenormalizer() ]);
    }

    /**
     * @throws ExceptionInterface
     */
    public function create(string|null $salesChannelId = null): PluginConfigStructInterface
    {
        if (true === $this->withoutDatabase) {
            return new PluginConfigStruct();
        }

        if (false === $this->withoutDatabase) {
            return $this->createConfigStruct($salesChannelId);
        }

        try {
            $this->withoutDatabase = false;

            return $this->createConfigStruct($salesChannelId);
        } catch (Exception) {
            // kernel booted without database connection
            $this->withoutDatabase = true;

            return new PluginConfigStruct();
        }
    }

    #[\Override]
    public function reset(): void
    {
        $this->configs         = [];
        $this->withoutDatabase = null;
    }

    /**
     * @throws ExceptionInterface
     */
    private function createConfigStruct(string|null $salesChannelId = null): PluginConfigStructInterface
    {
        $salesChannelId ??= $this->getDefaultSalesChannelId();
        $cacheKey = $salesChannelId ?? 'null';

        if (isset($this->configs[$cacheKey])) {
            return $this->configs[$cacheKey];
        }
        /** @var PluginConfigStructInterface $denormalizedObject */
        $denormalizedObject = $this->serializer->denormalize(
            (array) $this->systemConfig->get(self::CONFIG_DOMAIN, $salesChannelId),
            PluginConfigStruct::class,
        );
        $this->configs[$cacheKey] = $denormalizedObject;

        return $denormalizedObject;
    }

    private function getDefaultSalesChannelId(): string|null
    {
        $request = $this->requestStack->getCurrentRequest();

        if (null === $request) {
            return null;
        }

        if (!$request->attributes->has(PlatformRequest::ATTRIBUTE_SALES_CHANNEL_ID)) {
            return null;
        }

        return $request->attributes->getString(PlatformRequest::ATTRIBUTE_SALES_CHANNEL_ID);
    }
}
