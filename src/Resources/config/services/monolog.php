<?php

declare(strict_types=1);

use PayoneCommercePlatform\Shopware6\Monolog\DatabaseHandler;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

return static function (ContainerConfigurator $container): void {
    $container->extension('monolog', [
        'channels' => [ 'payone_commerce_platform' ],
        'handlers' => [
            'payone_commerce_platform' => [
                'type'     => 'service',
                'id'       => DatabaseHandler::class,
                'channels' => [ 'payone_commerce_platform' ],
            ],
        ],
    ]);
};
