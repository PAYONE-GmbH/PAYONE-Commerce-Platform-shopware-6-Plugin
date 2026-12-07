<?php

declare(strict_types=1);

use Doctrine\DBAL\Connection;
use PayoneCommercePlatform\Shopware6\Integration\Security\SensitiveDataSanitizer;
use PayoneCommercePlatform\Shopware6\Integration\Serialization\JsonSerializer;
use PayoneCommercePlatform\Shopware6\Monolog\DatabaseHandler;
use PayoneCommercePlatform\Shopware6\Monolog\SanitizingProcessor;
use PayoneCommercePlatform\Shopware6\PaymentMethod\PcpPaymentMethodRegistry;
use PayoneCommercePlatform\Shopware6\PaymentMethod\PcpPaymentMethodRegistryServiceFactory;
use PayoneCommercePlatform\Shopware6\Service\PaymentProfileResolver;
use PayoneCommercePlatform\Shopware6\Service\PluginConfigFactory;
use PayoneCommercePlatform\Shopware6\Struct\PluginConfigStructInterface;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\param;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\tagged_iterator;

return static function (ContainerConfigurator $container): void {
    $container->import('services/parameters.php');
    $container->import('services/monolog.php');
    $container->import('services/scheduled_task.php');
    $container->import('services/entities.php');
    $container->import('services/controller.php');
    $container->import('services/payone.php');
    $container->import('services/integration.php');
    $container->import('services/provider.php');

    $services = $container->services();

    $services->set(PluginConfigFactory::class)
        ->tag('kernel.reset', [ 'method' => 'reset' ])
        ->args([
            service(SystemConfigService::class),
            service('request_stack'),
        ]);

    $services->set(PcpPaymentMethodRegistry::class)
        ->factory([ PcpPaymentMethodRegistryServiceFactory::class, 'create' ]);

    $services->set(PaymentProfileResolver::class)
        ->args([
            service('payone_commerce_platform_payment_profile.repository'),
            service(PluginConfigFactory::class),
            service(PcpPaymentMethodRegistry::class),
            tagged_iterator('payone_commerce_platform.extra_config_denormalizer'),
        ]);

    $services->set('payone_commerce_platform.plugin_config', PluginConfigStructInterface::class)
        ->lazy()
        ->factory([ service(PluginConfigFactory::class), 'create' ])
        ->tag('proxy', [ 'interface' => PluginConfigStructInterface::class ]);

    $services->set(SanitizingProcessor::class)
        ->args([ service(SensitiveDataSanitizer::class) ])
        ->tag('monolog.processor', [ 'channel' => 'payone_commerce_platform' ]);

    $services->set(DatabaseHandler::class)
        ->args([
            service('request_stack'),
            service(Connection::class),
            service(PluginConfigFactory::class),
            service(JsonSerializer::class),
            service(SensitiveDataSanitizer::class),
            param('payone_commerce_platform_log_level'),
        ]);
};
