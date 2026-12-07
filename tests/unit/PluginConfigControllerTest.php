<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Tests\Unit;

use PayoneCommercePlatform\Shopware6\Controller\PluginConfigController;
use PHPUnit\Framework\TestCase;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Component\HttpFoundation\Request;

class PluginConfigControllerTest extends TestCase
{
    public function testSecretsAreMaskedAndOtherSettingsAreKept(): void
    {
        $systemConfig = $this->createMock(SystemConfigService::class);
        $systemConfig->expects(self::once())
            ->method('getDomain')
            ->with('PayoneCommercePlatform.config', 'channel', true)
            ->willReturn([
                'PayoneCommercePlatform.config.merchantId'    => '18450',
                'PayoneCommercePlatform.config.apiKey'        => 'key',
                'PayoneCommercePlatform.config.apiSecret'     => 'live-secret',
                'PayoneCommercePlatform.config.testApiSecret' => '',
            ]);

        $response = (new PluginConfigController($systemConfig))->config(new Request([ 'salesChannelId' => 'channel' ]));
        $content  = (string) $response->getContent();

        self::assertSame(
            [
                'PayoneCommercePlatform.config.merchantId'    => '18450',
                'PayoneCommercePlatform.config.apiKey'        => 'key',
                'PayoneCommercePlatform.config.apiSecret'     => '••••••••',
                'PayoneCommercePlatform.config.testApiSecret' => '',
            ],
            json_decode($content, true, flags: \JSON_THROW_ON_ERROR),
        );
        self::assertStringNotContainsString('live-secret', $content);
    }

    public function testWithoutASalesChannelTheGlobalValuesAreReturned(): void
    {
        $systemConfig = $this->createMock(SystemConfigService::class);
        $systemConfig->expects(self::once())->method('getDomain')->with('PayoneCommercePlatform.config', null, true)->willReturn([]);

        $response = (new PluginConfigController($systemConfig))->config(new Request());

        self::assertSame('{}', $response->getContent());
    }
}
