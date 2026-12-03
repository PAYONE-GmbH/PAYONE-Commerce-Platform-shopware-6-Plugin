<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Tests\Unit;

use Doctrine\DBAL\Exception as DBALException;
use PayoneCommercePlatform\Shopware6\Service\PluginConfigFactory;
use PayoneCommercePlatform\Shopware6\Struct\PluginConfigStruct;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Component\HttpFoundation\RequestStack;

class PluginConfigFactoryTest extends TestCase
{
    private MockObject|SystemConfigService $systemConfigMock;

    private MockObject|RequestStack $requestStackMock;

    protected function setUp(): void
    {
        parent::setUp();

        if (false === \class_exists(PluginConfigFactory::class)) {
            $this->markTestSkipped(\sprintf('%s class does not exist.', PluginConfigFactory::class));

            return;
        }

        $this->systemConfigMock = $this->createMock(SystemConfigService::class);
        $this->requestStackMock = $this->createMock(RequestStack::class);

        $this->systemConfigMock
            ->method('get')
            ->willThrowException($this->createMock(DBALException::class))
        ;
    }

    public function testHasWithoutDatabaseProperty(): void
    {
        $this->assertObjectHasProperty(
            'withoutDatabase',
            new PluginConfigFactory($this->systemConfigMock, $this->requestStackMock),
            \sprintf('The %s class requires the property "withoutDatabase".', PluginConfigFactory::class),
        );
    }

    public function testDefaultValue(): void
    {
        $reflection = new \ReflectionClass(PluginConfigFactory::class);
        $property   = $reflection->getProperty('withoutDatabase');

        $this->assertNull(
            $property->getDefaultValue(),
            'Default value of withoutDatabase property should be null.',
        );
    }

    public function testDatabaselessExecution(): void
    {
        $pluginConfigFactory = new PluginConfigFactory($this->systemConfigMock, $this->requestStackMock);
        $pluginConfigStruct  = $pluginConfigFactory->create();
        $reflection          = new \ReflectionClass($pluginConfigFactory);
        $property            = $reflection->getProperty('withoutDatabase');

        $this->assertTrue(
            $property->getValue($pluginConfigFactory),
            'Property withoutDatabase should be true after the exception was caught.'
        );

        $this->assertInstanceOf(PluginConfigStruct::class, $pluginConfigStruct);
    }
}
