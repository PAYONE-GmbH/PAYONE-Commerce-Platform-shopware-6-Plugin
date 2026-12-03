<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Controller;

use PayoneCommercePlatform\Shopware6\Core\Content\PaymentProfile\PaymentProfileCollection;
use PayoneCommercePlatform\Shopware6\Core\Payone\Contract\PayoneGatewayFactoryInterface;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\ApiCredentialsDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Enum\Environment;
use PayoneCommercePlatform\Shopware6\Core\Payone\Exception\PayoneException;
use PayoneCommercePlatform\Shopware6\Core\Payone\Request\Authentication\GetAuthenticationTokensRequest;
use PayoneCommercePlatform\Shopware6\Integration\Logging\ApiAudit;
use PayoneCommercePlatform\Shopware6\Service\PaymentProfileResolver;
use PayoneCommercePlatform\Shopware6\Service\PluginConfigFactory;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

#[Route(defaults: [ '_routeScope' => [ 'api' ] ])]
final class TestConnectionController extends AbstractController
{
    public function __construct(
        private readonly PaymentProfileResolver $paymentProfileResolver,
        private readonly PluginConfigFactory $pluginConfigFactory,
        private readonly EntityRepository $paymentProfileRepository,
        private readonly LoggerInterface $payoneCommercePlatformLogger,
        private readonly PayoneGatewayFactoryInterface $payoneGatewayFactory,
        private readonly ApiAudit $audit,
    ) {
    }

    #[Route(
        path: '/api/_action/payone-commerce-platform/test-connection',
        name: 'api.action.payone_commerce_platform.test_payment_method_connection',
        methods: [ 'POST' ],
        defaults: [ '_acl' => [ 'payone_commerce_platform_payment_profile:update' ] ],
    )]
    public function testConnection(Request $request, Context $context): JsonResponse
    {
        $paymentMethodId = $request->request->getString('paymentMethodId');
        $salesChannelId  = $request->request->getString('salesChannelId');
        $salesChannelId  = '' === $salesChannelId ? null : $salesChannelId;
        $pluginConfig    = $this->pluginConfigFactory->create($salesChannelId);
        // Explicit value wins; callers that don't send one (e.g. the list page) fall back to the
        // active environment. Normalized to a literal here, once, for safe comparisons below.
        $environment = $request->request->getString('environment');
        $environment = '' !== $environment ? $environment : $pluginConfig->getEnvironment();

        if (!in_array(
            $environment,
            [ 'test', 'live' ],
            true,
        )) {
            return new JsonResponse([ 'success' => false, 'message' => 'Invalid environment.' ], 400);
        }
        $effectiveConfig = '' !== $paymentMethodId ? $this->paymentProfileResolver->resolveEffectiveConfig(
            $paymentMethodId,
            $salesChannelId,
            $context,
        ) : null;
        // Merchant ID is shared across environments. The caller must send the apiKey/secret
        // matching $environment — never Live while testing 'test', or vice versa.
        $merchantId = $this->firstNonEmpty(
            $request->request->getString('merchantId'),
            $effectiveConfig?->getMerchantId() ?? '',
            $pluginConfig->getMerchantId(),
        );

        if ('test' === $environment) {
            $apiKey = $this->firstNonEmpty(
                $request->request->getString('apiKey'),
                $effectiveConfig?->getTestApiKey() ?? '',
                $pluginConfig->getTestApiKey(),
            );
            $apiSecret = $this->firstNonEmpty(
                $request->request->getString('apiSecret'),
                $effectiveConfig?->getTestApiSecret() ?? '',
                $pluginConfig->getTestApiSecret(),
            );
            $technicalName = $effectiveConfig?->getTechnicalName() ?? 'test configuration';
        } else {
            $apiKey = $this->firstNonEmpty(
                $request->request->getString('apiKey'),
                $effectiveConfig?->getApiKey() ?? '',
                $pluginConfig->getApiKey(),
            );
            $apiSecret = $this->firstNonEmpty(
                $request->request->getString('apiSecret'),
                $effectiveConfig?->getApiSecret() ?? '',
                $pluginConfig->getApiSecret(),
            );
            $technicalName = $effectiveConfig?->getTechnicalName() ?? 'live configuration';
        }
        $result = $this->performTest(
            $merchantId,
            $apiKey,
            $apiSecret,
            $environment,
        );
        $this->logResult(
            '' !== $paymentMethodId ? $paymentMethodId : null,
            $technicalName,
            $salesChannelId,
            $merchantId,
            $environment,
            $result,
        );

        return new JsonResponse($result);
    }

    #[Route(
        path: '/api/_action/payone-commerce-platform/test-connection/all',
        name: 'api.action.payone_commerce_platform.test_all_payment_methods_connection',
        methods: [ 'POST' ],
        defaults: [ '_acl' => [ 'payone_commerce_platform_payment_profile:update' ] ],
    )]
    public function testAllConnections(Context $context): JsonResponse
    {
        $criteria = new Criteria();
        $criteria->addFilter(new EqualsFilter('active', true));
        /** @var PaymentProfileCollection $profiles */
        $profiles = $this->paymentProfileRepository->search($criteria, $context)->getEntities();
        // Dedupe the real API call per environment+credential combo, but still log once per profile.
        /** @var array<string, array<string, array<string, array<string, array{success: bool, message?: string}>>>> $testedCredentials */
        $testedCredentials = [];
        /** @var array<string, array{success: bool, message?: string}> $resultsByProfileId */
        $resultsByProfileId = [];

        foreach ($profiles as $profile) {
            $effectiveConfig = $this->paymentProfileResolver->resolveEffectiveConfig(
                $profile->getPaymentMethodId(),
                $profile->getSalesChannelId(),
                $context,
            );

            if (null === $effectiveConfig) {
                continue;
            }
            // environment is global-only (not on PaymentProfileConfigStruct), read per sales channel.
            $environment = $this->pluginConfigFactory->create($profile->getSalesChannelId())->getEnvironment();
            $merchantId  = $effectiveConfig->getMerchantId();
            $apiKey      = 'test' === $environment ? $effectiveConfig->getTestApiKey() : $effectiveConfig->getApiKey();
            $apiSecret   = 'test' === $environment ? $effectiveConfig->getTestApiSecret() : $effectiveConfig->getApiSecret();
            $result      = $testedCredentials[$environment][$merchantId][$apiKey][$apiSecret] ??= $this->performTest(
                $merchantId,
                $apiKey,
                $apiSecret,
                $environment,
            );
            $this->logResult(
                $profile->getPaymentMethodId(),
                $effectiveConfig->getTechnicalName(),
                $profile->getSalesChannelId(),
                $merchantId,
                $environment,
                $result,
            );
            $resultsByProfileId[$profile->getId()] = $result;
        }

        return new JsonResponse([ 'results' => $resultsByProfileId ]);
    }

    private function firstNonEmpty(#[\SensitiveParameter] string ...$values): string
    {
        foreach ($values as $value) {
            if ('' !== $value) {
                return $value;
            }
        }

        return '';
    }

    /**
     * @return array{success: bool, message?: string}
     */
    private function performTest(
        string $merchantId,
        string $apiKey,
        #[\SensitiveParameter]
        string $apiSecret,
        string $environment,
    ): array {
        if ('' === $merchantId || '' === $apiKey || '' === $apiSecret) {
            return [
                'success' => false,
                'message' => 'test' === $environment ? 'Merchant ID and the Test API key/secret must be configured (either on the profile or in the plugin\'s general configuration).' : 'Merchant ID and the Live API key/secret must be configured (either on the profile or in the plugin\'s general configuration).',
            ];
        }

        try {
            $credentials = new ApiCredentialsDto(
                $apiKey,
                $apiSecret,
                'test' === $environment ? Environment::Test : Environment::Live,
            );
            $authentication = $this->payoneGatewayFactory->authenticationByCredentials($credentials);
            $this->audit->call(
                'authentication.test_connection',
                new GetAuthenticationTokensRequest($merchantId),
                static fn (GetAuthenticationTokensRequest $request) => $authentication->createToken($request),
                [ 'type' => 'configuration', 'environment' => $environment ],
            );

            return [ 'success' => true ];
        } catch (PayoneException $exception) {
            $message = 'PAYONE connection failed. Check the credentials and API configuration.';
        }

        return [ 'success' => false, 'message' => $message ];
    }

    /**
     * @param array{success: bool, message?: string} $result
     */
    private function logResult(
        string|null $paymentMethodId,
        string $technicalName,
        string|null $salesChannelId,
        string $merchantId,
        string $environment,
        array $result,
    ): void {
        $context = [
            'payment_method_id' => $paymentMethodId,
            'sales_channel_id'  => $salesChannelId,
            'merchant_id'       => $merchantId,
            'environment'       => $environment,
            'type'              => 'configuration',
        ];

        if ($result['success']) {
            $this->payoneCommercePlatformLogger->info(\sprintf('Test connection for "%s" succeeded.', $technicalName), $context);

            return;
        }
        $this->payoneCommercePlatformLogger->error(
            \sprintf(
                'Test connection for "%s" failed: %s',
                $technicalName,
                $result['message'] ?? 'unknown error',
            ),
            $context,
        );
    }
}
