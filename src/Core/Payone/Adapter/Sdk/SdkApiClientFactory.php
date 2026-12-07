<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Adapter\Sdk;

use GuzzleHttp\Client;
use GuzzleHttp\HandlerStack;
use PayoneCommercePlatform\Sdk\ApiClient\AuthenticationApiClient;
use PayoneCommercePlatform\Sdk\ApiClient\CheckoutApiClient;
use PayoneCommercePlatform\Sdk\ApiClient\CommerceCaseApiClient;
use PayoneCommercePlatform\Sdk\ApiClient\OrderManagementCheckoutActionsApiClient;
use PayoneCommercePlatform\Sdk\ApiClient\PaymentExecutionApiClient;
use PayoneCommercePlatform\Sdk\ApiClient\PaymentInformationApiClient;
use PayoneCommercePlatform\Sdk\ApiClient\PaymentIntentApiClient;
use PayoneCommercePlatform\Sdk\CommunicatorConfiguration;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\ApiCredentialsDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Enum\Environment;
use PayoneCommercePlatform\Shopware6\Core\Payone\Exception\PayoneConfigurationException;
use PayoneCommercePlatform\Shopware6\Integration\Logging\HttpExchangeRecorder;

final readonly class SdkApiClientFactory
{
    public function __construct(
        private HttpExchangeRecorder $exchanges,
    ) {
    }

    public function commerceCase(ApiCredentialsDto $credentials): CommerceCaseApiClient
    {
        return new CommerceCaseApiClient($this->createConfiguration($credentials));
    }

    public function checkout(ApiCredentialsDto $credentials): CheckoutApiClient
    {
        return new CheckoutApiClient($this->createConfiguration($credentials));
    }

    public function orderManagement(ApiCredentialsDto $credentials): OrderManagementCheckoutActionsApiClient
    {
        return new OrderManagementCheckoutActionsApiClient($this->createConfiguration($credentials));
    }

    public function authentication(ApiCredentialsDto $credentials): AuthenticationApiClient
    {
        return new AuthenticationApiClient($this->createConfiguration($credentials));
    }

    public function paymentExecution(ApiCredentialsDto $credentials): PaymentExecutionApiClient
    {
        return new PaymentExecutionApiClient($this->createConfiguration($credentials));
    }

    public function paymentInformation(ApiCredentialsDto $credentials): PaymentInformationApiClient
    {
        return new PaymentInformationApiClient($this->createConfiguration($credentials));
    }

    public function paymentIntent(ApiCredentialsDto $credentials): PaymentIntentApiClient
    {
        return new PaymentIntentApiClient($this->createConfiguration($credentials));
    }

    private function createConfiguration(ApiCredentialsDto $credentials): CommunicatorConfiguration
    {
        if ('' === $credentials->apiKey || '' === $credentials->apiSecret) {
            throw new PayoneConfigurationException('PAYONE API key and secret must not be empty.');
        }
        $hosts   = CommunicatorConfiguration::getPredefinedHosts();
        $hostKey = Environment::Test === $credentials->environment ? 'preprod' : 'prod';
        $handler = HandlerStack::create();
        $handler->push($this->exchanges->middleware(), HttpExchangeRecorder::MIDDLEWARE);
        // Pushed last, so it runs outermost: the recorder logs PAYONE's raw answer, the SDK reads the cleaned one.
        $handler->push(SdkResponseCompatibility::middleware(), SdkResponseCompatibility::MIDDLEWARE);

        return new CommunicatorConfiguration(
            apiKey: $credentials->apiKey,
            apiSecret: $credentials->apiSecret,
            host: $hosts[$hostKey]['url'],
            integrator: 'NetInventors PayoneCommercePlatform',
            // The SDK default sends php_uname() (host name, kernel) to PAYONE; the OS family is enough.
            serverMetaInfo: [
                'platformIdentifier' => sprintf('%s; php version %s', \PHP_OS_FAMILY, \PHP_VERSION),
                'sdkIdentifier'      => 'PHPServerSDK/v' . CommunicatorConfiguration::SDK_VERSION,
                'sdkCreator'         => 'PAYONE GmbH',
            ],
            httpClient: new Client(
                [
                    'handler'         => $handler,
                    'connect_timeout' => 5.0,
                    'timeout'         => 20.0,
                    'allow_redirects' => false,
                ],
            ),
        );
    }
}
