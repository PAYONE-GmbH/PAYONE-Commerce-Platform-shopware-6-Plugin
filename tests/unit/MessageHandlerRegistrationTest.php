<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\PhpFileLoader;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

final class MessageHandlerRegistrationTest extends TestCase
{
    /**
     * Symfony only turns #[AsMessageHandler] into a messenger handler for autoconfigured services.
     * Without it, scheduled tasks are queued but fail with "No handler for message".
     */
    public function testEveryMessageHandlerServiceIsAutoconfigured(): void
    {
        $root      = dirname(__DIR__, 2);
        $container = new ContainerBuilder();
        $container->setParameter('kernel.project_dir', $root);
        $loader = new PhpFileLoader($container, new FileLocator($root . '/src/Resources/config/services'));
        $loader->load('integration.php');
        $loader->load('scheduled_task.php');
        $handlers = [];

        foreach ($container->getDefinitions() as $id => $definition) {
            $class = $definition->getClass() ?? $id;

            if (!class_exists($class) || [] === (new \ReflectionClass($class))->getAttributes(AsMessageHandler::class)) {
                continue;
            }
            $handlers[] = $class;
            self::assertTrue($definition->isAutoconfigured(), $class . ' must be autoconfigured to be registered as message handler.');
        }

        self::assertNotEmpty($handlers);
    }
}
