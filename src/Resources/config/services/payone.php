<?php

declare(strict_types=1);

use PayoneCommercePlatform\Shopware6\Core\Payone\Adapter\Sdk\PayoneGatewayFactory;
use PayoneCommercePlatform\Shopware6\Core\Payone\Adapter\Sdk\SdkApiClientFactory;
use PayoneCommercePlatform\Shopware6\Core\Payone\Contract\ApiCredentialsProviderInterface;
use PayoneCommercePlatform\Shopware6\Core\Payone\Contract\PayoneGatewayFactoryInterface;
use PayoneCommercePlatform\Shopware6\Core\Payone\Mapper\CheckoutSdkMapper;
use PayoneCommercePlatform\Shopware6\Core\Payone\Mapper\CommerceCaseSdkMapper;
use PayoneCommercePlatform\Shopware6\Core\Payone\Mapper\CommonSdkMapper;
use PayoneCommercePlatform\Shopware6\Core\Payone\Mapper\OrderManagementSdkMapper;
use PayoneCommercePlatform\Shopware6\Core\Payone\Mapper\PayoneErrorMapper;
use PayoneCommercePlatform\Shopware6\Core\Payone\Mapper\PaymentExecutionSdkMapper;
use PayoneCommercePlatform\Shopware6\Core\Payone\Mapper\PaymentInformationSdkMapper;
use PayoneCommercePlatform\Shopware6\Core\Payone\Mapper\PaymentIntentSdkMapper;
use PayoneCommercePlatform\Shopware6\Core\Payone\Mapper\PaymentMethodSdkMapper;
use PayoneCommercePlatform\Shopware6\Core\Payone\Mapper\SdkQueryMapper;
use PayoneCommercePlatform\Shopware6\Core\Payone\Mapper\SdkResponseMapper;
use PayoneCommercePlatform\Shopware6\Integration\Logging\HttpExchangeRecorder;
use PayoneCommercePlatform\Shopware6\Service\PayoneApiCredentialsProvider;
use PayoneCommercePlatform\Shopware6\Service\PluginConfigFactory;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    $services->set(CommonSdkMapper::class);

    $services->set(PaymentMethodSdkMapper::class)
        ->args([ service(CommonSdkMapper::class) ]);

    $services->set(CheckoutSdkMapper::class)
        ->args([ service(CommonSdkMapper::class), service(PaymentMethodSdkMapper::class) ]);

    $services->set(CommerceCaseSdkMapper::class)
        ->args([ service(CommonSdkMapper::class), service(CheckoutSdkMapper::class) ]);

    $services->set(OrderManagementSdkMapper::class)
        ->args([ service(CommonSdkMapper::class), service(PaymentMethodSdkMapper::class) ]);

    $services->set(PaymentExecutionSdkMapper::class)
        ->args([ service(CommonSdkMapper::class), service(PaymentMethodSdkMapper::class) ]);

    $services->set(PaymentInformationSdkMapper::class);

    $services->set(PaymentIntentSdkMapper::class)
        ->args([ service(CommonSdkMapper::class) ]);

    $services->set(SdkQueryMapper::class);
    $services->set(SdkResponseMapper::class);
    $services->set(PayoneErrorMapper::class);
    $services->set(SdkApiClientFactory::class)
        ->args([ service(HttpExchangeRecorder::class) ]);

    $services->set(PayoneApiCredentialsProvider::class)
        ->args([ service(PluginConfigFactory::class) ]);

    $services->alias(ApiCredentialsProviderInterface::class, PayoneApiCredentialsProvider::class);

    $services->set(PayoneGatewayFactory::class)
        ->args([
            service(SdkApiClientFactory::class),
            service(ApiCredentialsProviderInterface::class),
            service(CommerceCaseSdkMapper::class),
            service(CheckoutSdkMapper::class),
            service(OrderManagementSdkMapper::class),
            service(PaymentExecutionSdkMapper::class),
            service(PaymentInformationSdkMapper::class),
            service(PaymentIntentSdkMapper::class),
            service(SdkQueryMapper::class),
            service(SdkResponseMapper::class),
            service(PayoneErrorMapper::class),
        ]);

    $services->alias(PayoneGatewayFactoryInterface::class, PayoneGatewayFactory::class);
};
