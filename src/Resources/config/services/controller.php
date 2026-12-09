<?php

declare(strict_types=1);

use Doctrine\DBAL\Connection;
use PayoneCommercePlatform\Shopware6\Controller\PluginConfigController;
use PayoneCommercePlatform\Shopware6\Controller\TestConnectionController;
use PayoneCommercePlatform\Shopware6\Controller\UpdateCheckController;
use PayoneCommercePlatform\Shopware6\Controller\WebhookOverviewController;
use PayoneCommercePlatform\Shopware6\Core\Payone\Contract\PayoneGatewayFactoryInterface;
use PayoneCommercePlatform\Shopware6\Integration\Logging\ApiAudit;
use PayoneCommercePlatform\Shopware6\Service\PaymentProfileResolver;
use PayoneCommercePlatform\Shopware6\Service\PluginConfigFactory;
use PayoneCommercePlatform\Shopware6\UpdateCheck\UpdateChecker;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    $services->set(PluginConfigController::class)
        ->public()
        ->call('setContainer', [ service('service_container') ])
        ->args([ service(SystemConfigService::class) ]);

    $services->set(TestConnectionController::class)
        ->public()
        ->call('setContainer', [ service('service_container') ])
        ->args([
            service(PaymentProfileResolver::class),
            service(PluginConfigFactory::class),
            service('payone_commerce_platform_payment_profile.repository'),
            service('monolog.logger.payone_commerce_platform'),
            service(PayoneGatewayFactoryInterface::class),
            service(ApiAudit::class),
        ]);

    $services->set(UpdateCheckController::class)
        ->public()
        ->call('setContainer', [ service('service_container') ])
        ->args([
            service(UpdateChecker::class),
            service('user_config.repository'),
        ]);

    $services->set(WebhookOverviewController::class)
        ->public()
        ->call('setContainer', [ service('service_container') ])
        ->args([
            service(Connection::class),
            service(PluginConfigFactory::class),
        ]);
};
