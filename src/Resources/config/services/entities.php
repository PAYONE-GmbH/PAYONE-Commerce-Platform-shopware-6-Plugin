<?php

declare(strict_types=1);

use PayoneCommercePlatform\Shopware6\Core\Content\Log\PayoneCommercePlatformLogDefinition;
use PayoneCommercePlatform\Shopware6\Core\Content\PaymentProfile\PaymentProfileDefinition;
use PayoneCommercePlatform\Shopware6\Core\Content\PaymentProfile\PaymentProfileSecretCriteriaSubscriber;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    $services->set(PayoneCommercePlatformLogDefinition::class)
        ->tag('shopware.entity.definition', [ 'entity' => 'payone_commerce_platform_log' ]);

    $services->set(PaymentProfileDefinition::class)
        ->tag('shopware.entity.definition', [ 'entity' => 'payone_commerce_platform_payment_profile' ]);

    $services->set(PaymentProfileSecretCriteriaSubscriber::class)
        ->tag('kernel.event_subscriber');
};
