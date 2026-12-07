<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Tests\Structural;

use PayoneCommercePlatform\Sdk\ApiClient\AuthenticationApiClient;
use PayoneCommercePlatform\Sdk\ApiClient\CheckoutApiClient;
use PayoneCommercePlatform\Sdk\ApiClient\CommerceCaseApiClient;
use PayoneCommercePlatform\Sdk\ApiClient\OrderManagementCheckoutActionsApiClient;
use PayoneCommercePlatform\Sdk\ApiClient\PaymentExecutionApiClient;
use PayoneCommercePlatform\Sdk\ApiClient\PaymentInformationApiClient;
use PayoneCommercePlatform\Sdk\ApiClient\PaymentIntentApiClient;
use PayoneCommercePlatform\Shopware6\Core\Payone\Contract\AuthenticationGatewayInterface;
use PayoneCommercePlatform\Shopware6\Core\Payone\Contract\CheckoutGatewayInterface;
use PayoneCommercePlatform\Shopware6\Core\Payone\Contract\CommerceCaseGatewayInterface;
use PayoneCommercePlatform\Shopware6\Core\Payone\Contract\OrderManagementGatewayInterface;
use PayoneCommercePlatform\Shopware6\Core\Payone\Contract\PaymentExecutionGatewayInterface;
use PayoneCommercePlatform\Shopware6\Core\Payone\Contract\PaymentInformationGatewayInterface;
use PayoneCommercePlatform\Shopware6\Core\Payone\Contract\PaymentIntentGatewayInterface;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

final class PayoneApiEndpointCoverageTest extends TestCase
{
    /** SDK endpoints the plugin does not use yet. Remove an entry when its gateway method is added. */
    private const NOT_COVERED_YET = [
        PaymentIntentApiClient::class . '::patchPaymentIntent',
    ];

    /**
     * @param class-string $apiClient
     * @param class-string $gatewayInterface
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('apiClientProvider')]
    public function testEverySdkEndpointHasAGatewayMethod(string $apiClient, string $gatewayInterface): void
    {
        $apiClientReflection = new ReflectionClass($apiClient);
        $gatewayReflection   = new ReflectionClass($gatewayInterface);
        $sdkEndpoints        = \array_filter(
            $apiClientReflection->getMethods(ReflectionMethod::IS_PUBLIC),
            static fn (ReflectionMethod $method): bool => $method->getDeclaringClass()->getName() === $apiClient
                && !\in_array($apiClient . '::' . $method->getName(), self::NOT_COVERED_YET, true),
        );
        self::assertCount(
            \count($sdkEndpoints),
            $gatewayReflection->getMethods(),
            \sprintf(
                '%s does not cover all public endpoints of %s.',
                $gatewayInterface,
                $apiClient,
            ),
        );
    }

    /** @return iterable<string, array{class-string, class-string}> */
    public static function apiClientProvider(): iterable
    {
        yield 'authentication' => [ AuthenticationApiClient::class, AuthenticationGatewayInterface::class ];
        yield 'checkout' => [ CheckoutApiClient::class, CheckoutGatewayInterface::class ];
        yield 'commerce case' => [ CommerceCaseApiClient::class, CommerceCaseGatewayInterface::class ];
        yield 'order management' => [
            OrderManagementCheckoutActionsApiClient::class,
            OrderManagementGatewayInterface::class,
        ];
        yield 'payment execution' => [ PaymentExecutionApiClient::class, PaymentExecutionGatewayInterface::class ];
        yield 'payment information' => [ PaymentInformationApiClient::class, PaymentInformationGatewayInterface::class ];
        yield 'payment intent' => [ PaymentIntentApiClient::class, PaymentIntentGatewayInterface::class ];
    }
}
