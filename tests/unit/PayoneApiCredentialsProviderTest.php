<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Tests\Unit;

use PayoneCommercePlatform\Shopware6\Core\Payone\Enum\Environment;
use PayoneCommercePlatform\Shopware6\Core\Payone\Exception\PayoneConfigurationException;
use PayoneCommercePlatform\Shopware6\Service\PayoneApiCredentialsProvider;
use PayoneCommercePlatform\Shopware6\Service\PluginConfigFactory;
use PHPUnit\Framework\TestCase;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Component\HttpFoundation\RequestStack;

final class PayoneApiCredentialsProviderTest extends TestCase
{
    public function testUsesTestCredentialsForTestEnvironment(): void
    {
        $provider = $this->createProvider([
            'environment'   => 'test',
            'apiKey'        => 'live-key',
            'apiSecret'     => 'live-secret',
            'testApiKey'    => 'test-key',
            'testApiSecret' => 'test-secret',
        ]);

        $credentials = $provider->get('sales-channel-id');

        self::assertSame(Environment::Test, $credentials->environment);
        self::assertSame('test-key', $credentials->apiKey);
        self::assertSame('test-secret', $credentials->apiSecret);
    }

    public function testUsesLiveCredentialsForLiveEnvironment(): void
    {
        $provider = $this->createProvider([
            'environment'   => 'live',
            'apiKey'        => 'live-key',
            'apiSecret'     => 'live-secret',
            'testApiKey'    => 'test-key',
            'testApiSecret' => 'test-secret',
        ]);

        $credentials = $provider->get('sales-channel-id');

        self::assertSame(Environment::Live, $credentials->environment);
        self::assertSame('live-key', $credentials->apiKey);
        self::assertSame('live-secret', $credentials->apiSecret);
    }

    public function testRejectsUnsupportedEnvironment(): void
    {
        $provider = $this->createProvider([
            'environment' => 'invalid',
        ]);

        $this->expectException(PayoneConfigurationException::class);
        $this->expectExceptionMessage('Unsupported PAYONE environment "invalid".');

        $provider->get('sales-channel-id');
    }

    /**
     * @param array<string, mixed> $config
     */
    private function createProvider(array $config): PayoneApiCredentialsProvider
    {
        $systemConfig = $this->createMock(SystemConfigService::class);
        $systemConfig
            ->expects(self::once())
            ->method('get')
            ->with(PluginConfigFactory::CONFIG_DOMAIN, 'sales-channel-id')
            ->willReturn($config)
        ;

        $pluginConfigFactory = new PluginConfigFactory(
            $systemConfig,
            $this->createMock(RequestStack::class),
        );

        return new PayoneApiCredentialsProvider($pluginConfigFactory);
    }
}
