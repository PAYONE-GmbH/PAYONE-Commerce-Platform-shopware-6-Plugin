<?php

declare(strict_types=1);

use PayoneCommercePlatform\Shopware6\Integration\Payment\AbstractPcpPaymentHandler;
use PayoneCommercePlatform\Shopware6\Provider\ApplePay\ApplePayCertificateStore;
use PayoneCommercePlatform\Shopware6\Provider\ApplePay\Controller\ApplePayCertificateController;
use PayoneCommercePlatform\Shopware6\Struct\PcpExtraConfigDenormalizerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

/*
 * Everything in a provider's folder is registered here without listing it: payment handlers, config denormalizers,
 * subscribers and controllers are recognized by type. Adding or removing a provider needs no change in this file,
 * only services with arguments that cannot be autowired are configured below.
 */
return static function (ContainerConfigurator $container): void {
    $services = $container->services()->defaults()->autowire()->autoconfigure();
    $services->instanceof(AbstractPcpPaymentHandler::class)
        ->tag('shopware.payment.method')
        ->tag('payone_commerce_platform.payment_handler');
    $services->instanceof(PcpExtraConfigDenormalizerInterface::class)
        ->tag('payone_commerce_platform.extra_config_denormalizer');
    $services->instanceof(AbstractController::class)
        ->public()
        ->call('setContainer', [ service('service_container') ]);
    $services->load('PayoneCommercePlatform\\Shopware6\\Provider\\', '../../../Provider/')
        ->exclude([
            '../../../Provider/*/PaymentMethod/',
            '../../../Provider/*/Struct/',
            '../../../Provider/*/*Exception.php',
        ]);

    $services->get(ApplePayCertificateStore::class)
        ->arg('$privateFilesystem', service('shopware.filesystem.private'))
        ->arg('$appSecret', '%kernel.secret%');
    $services->get(ApplePayCertificateController::class)
        ->arg('$paymentProfileRepository', service('payone_commerce_platform_payment_profile.repository'));
};
