<?php

declare(strict_types=1);

use Doctrine\DBAL\Connection;
use PayoneCommercePlatform\Shopware6\ScheduledTask\CleanLogTask;
use PayoneCommercePlatform\Shopware6\ScheduledTask\CleanLogTaskHandler;
use PayoneCommercePlatform\Shopware6\ScheduledTask\UpdateCheckTask;
use PayoneCommercePlatform\Shopware6\ScheduledTask\UpdateCheckTaskHandler;
use PayoneCommercePlatform\Shopware6\Service\PluginConfigFactory;
use PayoneCommercePlatform\Shopware6\UpdateCheck\UpdateChecker;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\param;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

return static function (ContainerConfigurator $container): void {
    // autoconfigure() is required for #[AsMessageHandler] on the task handlers to be picked up.
    $services = $container->services()->defaults()->autoconfigure();

    $services->set(CleanLogTask::class)
        ->tag('shopware.scheduled.task');

    $services->set(CleanLogTaskHandler::class)
        ->args([
            service('scheduled_task.repository'),
            service('payone_commerce_platform_log.repository'),
            service('payone_commerce_platform.plugin_config'),
            service('monolog.logger.payone_commerce_platform'),
            service(Connection::class),
        ]);

    $services->set(UpdateChecker::class)
        ->args([
            service('http_client'),
            service(SystemConfigService::class),
            service(Connection::class),
            service(PluginConfigFactory::class),
            service('monolog.logger.payone_commerce_platform'),
            param('kernel.shopware_version'),
        ]);

    $services->set(UpdateCheckTask::class)
        ->tag('shopware.scheduled.task');

    $services->set(UpdateCheckTaskHandler::class)
        ->args([
            service('scheduled_task.repository'),
            service('monolog.logger.payone_commerce_platform'),
            service(UpdateChecker::class),
        ]);
};
