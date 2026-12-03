<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Tests\Structural;

use PayoneCommercePlatform\Sdk\ApiClient\BaseApiClient;
use PayoneCommercePlatform\Sdk\ApiClient\PayByLinkApiClient;
use PayoneCommercePlatform\Shopware6\Core\Payone\Adapter\Sdk\SdkApiClientFactory;
use PayoneCommercePlatform\Shopware6\Core\Payone\Contract\PayoneGatewayFactoryInterface;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionNamedType;

final class PayoneApiClientCoverageTest extends TestCase
{
    // Pay by Link has no gateway in this plugin.
    private const EXCLUDED_API_CLIENTS = [ PayByLinkApiClient::class ];

    public function testEverySdkApiClientIsCoveredByTheGatewayFactories(): void
    {
        $sdkFactory = new ReflectionClass(SdkApiClientFactory::class);
        $gatewayFactory = new ReflectionClass(PayoneGatewayFactoryInterface::class);

        $coveredApiClients = [];
        foreach ($sdkFactory->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
            if ('__construct' === $method->getName()) {
                continue;
            }

            $returnType = $method->getReturnType();
            self::assertInstanceOf(ReflectionNamedType::class, $returnType);
            self::assertFalse($returnType->isBuiltin());

            $coveredApiClients[] = $returnType->getName();
            self::assertTrue(
                $gatewayFactory->hasMethod($method->getName()),
                \sprintf('Gateway factory is missing method %s().', $method->getName()),
            );
        }

        $baseApiClient = new ReflectionClass(BaseApiClient::class);
        $directory = \dirname((string) $baseApiClient->getFileName());

        $sdkApiClients = [];
        foreach (\glob($directory . '/*ApiClient.php') ?: [] as $file) {
            $className = 'PayoneCommercePlatform\\Sdk\\ApiClient\\' . \basename($file, '.php');
            $reflection = new ReflectionClass($className);

            if ($reflection->isAbstract() || BaseApiClient::class === $className) {
                continue;
            }

            if (\in_array($className, self::EXCLUDED_API_CLIENTS, true)) {
                continue;
            }

            $sdkApiClients[] = $className;
        }

        \sort($coveredApiClients);
        \sort($sdkApiClients);

        self::assertSame(
            $sdkApiClients,
            $coveredApiClients,
            'Not every PAYONE SDK API client is represented by SdkApiClientFactory.',
        );
    }
}
