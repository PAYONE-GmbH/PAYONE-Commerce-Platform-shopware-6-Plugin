<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Tests\Unit;

use PayoneCommercePlatform\Shopware6\Struct\PluginConfigStruct;
use PayoneCommercePlatform\Shopware6\Struct\PluginConfigStructInterface;
use PHPUnit\Framework\TestCase;

class PluginConfigStructTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (!\class_exists(PluginConfigStruct::class)) {
            $this->markTestSkipped(\sprintf('%s class does not exist.', PluginConfigStruct::class));
        }
    }

    public function testFinalClass(): void
    {
        $reflection = new \ReflectionClass(PluginConfigStruct::class);

        $this->assertTrue($reflection->isFinal(), \sprintf('Class %s must be final.', PluginConfigStruct::class));
    }

    public function testReadOnlyClass(): void
    {
        $reflection = new \ReflectionClass(PluginConfigStruct::class);

        $this->assertTrue($reflection->isReadOnly(), \sprintf('Class %s must be readonly.', PluginConfigStruct::class));
    }

    public function testImplementsInterface(): void
    {
        $this->assertContains(
            PluginConfigStructInterface::class,
            (array) \class_implements(PluginConfigStruct::class),
            \sprintf('%s must implement %s.', PluginConfigStruct::class, PluginConfigStructInterface::class),
        );
    }

    public function testDefaultActiveState(): void
    {
        $reflection = new \ReflectionClass(PluginConfigStruct::class);

        if (!$reflection->hasProperty('active')) {
            $this->markTestSkipped(\sprintf('%s class does not have $active property.', PluginConfigStruct::class));

            return;
        }

        $this->assertTrue(
            $reflection->getProperty('active')->isPrivate(),
            \sprintf('%s::$active property should be private.', PluginConfigStruct::class),
        );

        if (!$reflection->hasMethod('isActive')) {
            $this->markTestSkipped(\sprintf('%s class does not have isActive() method', PluginConfigStruct::class));

            return;
        }

        $pluginConfigStruct = new PluginConfigStruct();

        $this->assertFalse($pluginConfigStruct->isActive(), 'Default value of active property should be false.');
    }
}
