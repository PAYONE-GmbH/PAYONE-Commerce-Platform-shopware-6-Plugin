<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Provider\PayPal\Controller;

use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Checkout\PayPalCompletionDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Enum\AuthorizationMode;
use PayoneCommercePlatform\Shopware6\Core\Payone\Enum\Environment;
use PayoneCommercePlatform\Shopware6\Core\Payone\Request\Checkout\CompleteCheckoutRequest;
use PayoneCommercePlatform\Shopware6\Core\Payone\Request\PaymentExecution\CompletePaymentRequest;
use PayoneCommercePlatform\Shopware6\Integration\Logging\ApiAudit;
use PayoneCommercePlatform\Shopware6\Integration\Payment\OrderSnapshotBuilder;
use PayoneCommercePlatform\Shopware6\Integration\Payment\PaymentOrchestrator;
use PayoneCommercePlatform\Shopware6\Integration\Payment\PaymentSettings;
use PayoneCommercePlatform\Shopware6\Integration\Persistence\TransactionStore;
use PayoneCommercePlatform\Shopware6\Integration\Serialization\JsonSerializer;
use PayoneCommercePlatform\Shopware6\Provider\PayPal\PaymentMethod\PayPalV2PaymentMethod;
use PayoneCommercePlatform\Shopware6\Provider\PayPal\PayPalSdkSettings;
use PayoneCommercePlatform\Shopware6\Provider\PayPal\Struct\PayPalV2ExtraConfig;
use Psr\Log\LoggerInterface;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Storefront\Controller\StorefrontController;
use Shopware\Storefront\Page\GenericPageLoader;
use Shopware\Storefront\Page\GenericPageLoaderInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * PayPal JavaScript SDK flow: after the order is placed, the customer approves the PayPal order PAYONE created
 * with the PayPal button on this page. The approval is then confirmed at PAYONE (complete-order with
 * CONFIRM_ORDER_STATUS) and the customer continues to Shopware's finalize URL like after a redirect.
 *
 * The URL carries the transaction's return token, which is as secret and as long-lived as the return URL itself.
 *
 * @psalm-import-type TransactionRecord from TransactionStore
 */
#[Route(
    defaults: [
        '_routeScope'              => [ 'storefront' ],
        '_loginRequired'           => true,
        '_loginRequiredAllowGuest' => true,
    ],
)]
final class PayPalApprovalController extends StorefrontController
{
    public function __construct(
        private readonly TransactionStore $store,
        private readonly OrderSnapshotBuilder $orders,
        private readonly PaymentSettings $settings,
        private readonly PaymentOrchestrator $payments,
        private readonly ApiAudit $audit,
        private readonly JsonSerializer $json,
        #[Autowire(service: GenericPageLoader::class)]
        private readonly GenericPageLoaderInterface $pages,
        #[Autowire(service: 'monolog.logger.payone_commerce_platform')]
        private readonly LoggerInterface $logger,
    ) {
    }

    #[Route(
        path: '/pcp/paypal/{token}',
        name: 'frontend.pcp.paypal.approve',
        requirements: [ 'token' => '[a-f0-9]{32}' ],
        methods: [ 'GET' ],
    )]
    public function approve(string $token, Request $request, SalesChannelContext $context): Response
    {
        $record = $this->record($token, $context);
        $return = $this->returnLink($token);

        if (null === $this->payPalOrderId($record)) {
            // Nothing (more) to approve: Shopware's finalize decides with PAYONE's current state.
            return new RedirectResponse($return);
        }
        $profile     = $this->settings->profile($record['payment_method_id'], $record['sales_channel_id'], $context->getContext(), false);
        $config      = $profile->requireExtraConfig(PayPalV2ExtraConfig::class);
        $environment = Environment::tryFrom($record['environment']) ?? Environment::Live;
        $mode        = in_array($profile->getAuthorizationMethod(), [ 'sale', 'authorization' ], true)
            ? AuthorizationMode::Sale
            : AuthorizationMode::PreAuthorization;
        $sdkUrl = PayPalSdkSettings::sdkUrl($config, $environment, $record['currency'], $mode);

        if (null === $sdkUrl) {
            return new RedirectResponse($return);
        }
        $options = [
            'sdkUrl'      => $sdkUrl,
            'orderId'     => $this->payPalOrderId($record),
            'completeUrl' => $this->generateUrl('frontend.pcp.paypal.complete', [ 'token' => $token ]),
            'returnUrl'   => $return,
        ];

        $response = $this->renderStorefront(
            '@PayoneCommercePlatform/storefront/page/pcp/paypal-approve.html.twig',
            [
                'page'      => $this->pages->load($request, $context),
                'pcpPayPal' => $options + [ 'serialized' => $this->json->encode($options) ],
            ],
        );
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }

    /**
     * PayPal order of a just placed order, for the PayPal button that replaces the order submit button: its
     * createOrder submits the order form and then asks here for the PayPal order PAYONE created.
     */
    #[Route(
        path: '/pcp/paypal/{token}/order',
        name: 'frontend.pcp.paypal.order',
        requirements: [ 'token' => '[a-f0-9]{32}' ],
        defaults: [ 'XmlHttpRequest' => true ],
        methods: [ 'GET' ],
    )]
    public function order(string $token, SalesChannelContext $context): JsonResponse
    {
        $record  = $this->record($token, $context);
        $headers = [ 'Cache-Control' => 'no-store, private' ];

        if (null === $this->payPalOrderId($record)) {
            return $this->json([ 'redirect' => $this->returnLink($token) ], 200, $headers);
        }

        return $this->json(
            [
                'orderId'     => $this->payPalOrderId($record),
                'completeUrl' => $this->generateUrl('frontend.pcp.paypal.complete', [ 'token' => $token ]),
                'approveUrl'  => $this->generateUrl('frontend.pcp.paypal.approve', [ 'token' => $token ]),
            ],
            200,
            $headers,
        );
    }

    #[Route(
        path: '/pcp/paypal/{token}/complete',
        name: 'frontend.pcp.paypal.complete',
        requirements: [ 'token' => '[a-f0-9]{32}' ],
        defaults: [ 'XmlHttpRequest' => true ],
        methods: [ 'POST' ],
    )]
    public function complete(string $token, Request $request, SalesChannelContext $context): JsonResponse
    {
        $record  = $this->record($token, $context);
        $headers = [ 'Cache-Control' => 'no-store, private' ];

        if (strlen($request->getContent()) > 1024) {
            return $this->json([ 'error' => 'Invalid request.' ], 400, $headers);
        }

        try {
            /** @var mixed $orderId */
            $orderId = $this->json->decodeArray($request->getContent() ?: '{}', 4)['orderId'] ?? null;
        } catch (\Throwable) {
            $orderId = null;
        }

        // The button may only confirm the PayPal order that belongs to this transaction.
        if (!is_string($orderId) || ($record['snapshot']['payPalOrderId'] ?? null) !== $orderId) {
            return $this->json([ 'error' => 'Invalid request.' ], 400, $headers);
        }

        try {
            $this->store->locked(
                $record['order_transaction_id'],
                /** @param TransactionRecord $locked */
                function (array $locked) use ($context): void {
                    if ('pending' !== $locked['state'] || null === $locked['commerce_case_id'] || null === $locked['checkout_id']) {
                        return;
                    }
                    $gateway = $this->payments->gateway($locked, $context->getContext());
                    $log     = $this->payments->logContext($locked);
                    $method  = new PayPalCompletionDto(javaScriptSdkFlow: true);

                    if ('execution' === $locked['payment_flow'] && null !== $locked['payment_execution_id']) {
                        $this->audit->call(
                            'payment_execution.complete',
                            new CompletePaymentRequest(
                                $locked['merchant_id'],
                                $locked['commerce_case_id'],
                                $locked['checkout_id'],
                                $locked['payment_execution_id'],
                                $method,
                            ),
                            static fn (CompletePaymentRequest $request) => $gateway->paymentExecution()->complete($request),
                            $log,
                        );
                    } else {
                        $this->audit->call(
                            'checkout.complete',
                            new CompleteCheckoutRequest(
                                $locked['merchant_id'],
                                $locked['commerce_case_id'],
                                $locked['checkout_id'],
                                $method,
                            ),
                            static fn (CompleteCheckoutRequest $request) => $gateway->checkout()->complete($request),
                            $log,
                        );
                    }
                },
            );
            $this->payments->refresh($record['order_transaction_id'], $context->getContext());
        } catch (\Throwable $error) {
            $this->logger->error('PAYONE PayPal approval could not be confirmed.', [
                'order_transaction_id' => $record['order_transaction_id'],
                'exception_class'      => $error::class,
                'exception_message'    => $error->getMessage(),
            ]);

            return $this->json([ 'error' => 'The PayPal approval could not be confirmed.' ], 502, $headers);
        }

        return $this->json([ 'redirect' => $this->returnLink($token) ], 200, $headers);
    }

    /**
     * @return TransactionRecord
     */
    private function record(string $token, SalesChannelContext $context): array
    {
        $record = $this->store->findByReturnToken($token);

        if (null === $record
            || $record['sales_channel_id'] !== $context->getSalesChannelId()
            || PayPalV2PaymentMethod::TECHNICAL_NAME !== $record['technical_name']) {
            throw new NotFoundHttpException();
        }
        try {
            $order = $this->orders->load($record['order_transaction_id'], $context->getContext())->getOrder();
        } catch (\RuntimeException) {
            throw new NotFoundHttpException();
        }
        $customer = $context->getCustomer();

        // Only the customer who placed the order may approve it.
        if (null === $order || null === $customer || $order->getOrderCustomer()?->getCustomerId() !== $customer->getId()) {
            throw new NotFoundHttpException();
        }

        return $record;
    }

    /**
     * The PayPal order still waiting for the customer's approval, if any.
     *
     * @param TransactionRecord $record
     */
    private function payPalOrderId(array $record): string|null
    {
        $orderId = $record['snapshot']['payPalOrderId'] ?? null;

        return 'pending' === $record['state'] && null !== $orderId && '' !== $orderId ? $orderId : null;
    }

    private function returnLink(string $token): string
    {
        return $this->generateUrl('frontend.pcp.return', [ 'token' => $token ], UrlGeneratorInterface::ABSOLUTE_URL);
    }
}
