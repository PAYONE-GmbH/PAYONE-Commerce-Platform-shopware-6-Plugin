<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Tests\Integration;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use PayoneCommercePlatform\Shopware6\Core\Content\PaymentProfile\PaymentProfileDefinition;
use PayoneCommercePlatform\Shopware6\Core\Content\PaymentProfile\PaymentProfileEntity;
use PayoneCommercePlatform\Shopware6\Core\Payone\Contract\CheckoutGatewayInterface;
use PayoneCommercePlatform\Shopware6\Core\Payone\Contract\CommerceCaseGatewayInterface;
use PayoneCommercePlatform\Shopware6\Core\Payone\Contract\OrderManagementGatewayInterface;
use PayoneCommercePlatform\Shopware6\Core\Payone\Contract\PaymentExecutionGatewayInterface;
use PayoneCommercePlatform\Shopware6\Core\Payone\Contract\PayoneGatewayFactoryInterface;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Checkout\AmountSummaryDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Checkout\CheckoutResultDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Checkout\PaymentExecutionResultDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\CommerceCase\CommerceCaseCollectionDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\CommerceCase\CommerceCaseResultDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\LineItemResultDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\MerchantActionDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\MoneyDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\PaymentEventDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\PaymentResultDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\OrderManagement\DeliveryResultDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\PaymentExecution\PausePaymentResultDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\PaymentExecution\PaymentOperationResultDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Exception\PayoneCommunicationException;
use PayoneCommercePlatform\Shopware6\Integration\Aftersales\AftersalesService;
use PayoneCommercePlatform\Shopware6\Integration\Aftersales\DeliveryAftersalesResolver;
use PayoneCommercePlatform\Shopware6\Integration\Aftersales\OperationReconciler;
use PayoneCommercePlatform\Shopware6\Integration\Aftersales\PickupStateSynchronizer;
use PayoneCommercePlatform\Shopware6\Integration\Logging\ApiAudit;
use PayoneCommercePlatform\Shopware6\Integration\Payment\CheckoutSnapshot;
use PayoneCommercePlatform\Shopware6\Integration\Payment\CheckoutSynchronizer;
use PayoneCommercePlatform\Shopware6\Integration\Payment\OrderSnapshotBuilder;
use PayoneCommercePlatform\Shopware6\Integration\Payment\PaymentGatewayProvider;
use PayoneCommercePlatform\Shopware6\Integration\Payment\PaymentHandlerServices;
use PayoneCommercePlatform\Shopware6\Integration\Payment\PaymentOrchestrator;
use PayoneCommercePlatform\Shopware6\Integration\Payment\PaymentSettings;
use PayoneCommercePlatform\Shopware6\Integration\Payment\TransactionStateSynchronizer;
use PayoneCommercePlatform\Shopware6\Integration\Persistence\AftersalesQueueStore;
use PayoneCommercePlatform\Shopware6\Integration\Persistence\OperationStore;
use PayoneCommercePlatform\Shopware6\Integration\Persistence\TransactionStore;
use PayoneCommercePlatform\Shopware6\Integration\Security\SensitiveDataSanitizer;
use PayoneCommercePlatform\Shopware6\Integration\Security\StorefrontGuard;
use PayoneCommercePlatform\Shopware6\Integration\Security\WebhookKeyResolver;
use PayoneCommercePlatform\Shopware6\Integration\Security\WebhookSignature;
use PayoneCommercePlatform\Shopware6\Integration\Webhook\WebhookProcessor;
use PayoneCommercePlatform\Shopware6\Migration\Migration1785159649InitialRelease;
use PayoneCommercePlatform\Shopware6\Provider\PayPal\PaymentHandler\PayPalV2PaymentHandler;
use PayoneCommercePlatform\Shopware6\Service\PaymentProfileResolver;
use PayoneCommercePlatform\Shopware6\Service\PluginConfigFactory;
use PayoneCommercePlatform\Shopware6\Tests\Integration\PaymentFlow\AftersalesFlowTests;
use PayoneCommercePlatform\Shopware6\Tests\Integration\PaymentFlow\FinalizationFlowTests;
use PayoneCommercePlatform\Shopware6\Tests\Integration\PaymentFlow\LoggingFlowTests;
use PayoneCommercePlatform\Shopware6\Tests\Integration\PaymentFlow\SyncFlowTests;
use PayoneCommercePlatform\Shopware6\Tests\Integration\PaymentFlow\PaymentCreationFlowTests;
use PayoneCommercePlatform\Shopware6\Tests\Integration\PaymentFlow\PaymentMethodFlowTests;
use PayoneCommercePlatform\Shopware6\Tests\Integration\PaymentFlow\PickupFlowTests;
use PayoneCommercePlatform\Shopware6\Tests\Integration\PaymentFlow\WebhookFlowTests;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Shopware\Core\Checkout\Cart\Cart;
use Shopware\Core\Checkout\Cart\Price\Struct\CalculatedPrice;
use Shopware\Core\Checkout\Cart\Price\Struct\CartPrice;
use Shopware\Core\Checkout\Cart\Tax\Struct\CalculatedTaxCollection;
use Shopware\Core\Checkout\Cart\Tax\Struct\TaxRuleCollection;
use Shopware\Core\Checkout\Order\Aggregate\OrderAddress\OrderAddressEntity;
use Shopware\Core\Checkout\Order\Aggregate\OrderDelivery\OrderDeliveryEntity;
use Shopware\Core\Checkout\Order\Aggregate\OrderDeliveryPosition\OrderDeliveryPositionCollection;
use Shopware\Core\Checkout\Order\Aggregate\OrderDeliveryPosition\OrderDeliveryPositionEntity;
use Shopware\Core\Checkout\Order\Aggregate\OrderCustomer\OrderCustomerEntity;
use Shopware\Core\Checkout\Order\Aggregate\OrderLineItem\OrderLineItemCollection;
use Shopware\Core\Checkout\Order\Aggregate\OrderLineItem\OrderLineItemEntity;
use Shopware\Core\Checkout\Order\Aggregate\OrderTransaction\OrderTransactionEntity;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Checkout\Payment\Cart\PaymentTransactionStruct;
use Shopware\Core\Checkout\Payment\PaymentMethodEntity;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityCollection;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\EntitySearchResult;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\Framework\Validation\DataBag\RequestDataBag;
use Shopware\Core\System\Country\CountryEntity;
use Shopware\Core\System\Currency\CurrencyEntity;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Core\System\StateMachine\Aggregation\StateMachineState\StateMachineStateCollection;
use Shopware\Core\System\StateMachine\Aggregation\StateMachineState\StateMachineStateEntity;
use Shopware\Core\System\StateMachine\StateMachineRegistry;
use Shopware\Core\System\StateMachine\Transition;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Routing\RouterInterface;

/** Uses an isolated MariaDB/MySQL schema. No PAYONE requests or real credentials. */
final class PaymentFlowTest extends TestCase
{
    use PaymentCreationFlowTests;
    use WebhookFlowTests;
    use AftersalesFlowTests;
    use PaymentMethodFlowTests;
    use FinalizationFlowTests;
    use PickupFlowTests;
    use LoggingFlowTests;
    use SyncFlowTests;

    private Connection $db;

    private TransactionStore $store;

    private OperationStore $operations;

    private AftersalesQueueStore $queue;

    private EntityRepository $deliveryRepository;

    private PaymentOrchestrator $payments;

    private PaymentSettings $settings;

    private PluginConfigFactory $config;

    private TransactionStateSynchronizer $states;

    private StorefrontGuard $guard;

    private RequestStack $requests;

    private Request $request;

    private PaymentProfileEntity $profile;

    private OrderTransactionEntity $transaction;

    private MockObject&CommerceCaseGatewayInterface $cases;

    private MockObject&CheckoutGatewayInterface $checkouts;

    private MockObject&OrderManagementGatewayInterface $orders;

    private MockObject&PaymentExecutionGatewayInterface $executions;

    private array $stateIds;

    /** @var list<string> the transitions the state machine was asked for, in order */
    private array $transitions = [];

    private array $configValues = [];

    private const TX = '11111111111111111111111111111111';

    private const ORDER = '22222222222222222222222222222222';

    private const CHANNEL = '33333333333333333333333333333333';

    private const METHOD = '44444444444444444444444444444444';

    private const ITEM = '55555555555555555555555555555555';

    private const SECRET = 'integration-test-secret-only';

    protected function setUp(): void
    {
        if (!getenv('PCP_TEST_DB_NAME')) {
            $this->markTestSkipped(
                'Set PCP_TEST_DB_NAME and PCP_TEST_DB_SOCKET for the isolated integration database.',
            );
        }
        $name = (string) getenv('PCP_TEST_DB_NAME');

        if (!preg_match('/^pcp_test_[a-z0-9_]+$/', $name)) {
            throw new \RuntimeException('Integration tests only accept a pcp_test_ database.');
        }
        $params = [
            'driver'   => 'pdo_mysql',
            'user'     => getenv('PCP_TEST_DB_USER') ?: 'root',
            'password' => getenv('PCP_TEST_DB_PASSWORD') ?: '',
            'dbname'   => $name,
            'charset'  => 'utf8mb4',
        ];

        if (getenv('PCP_TEST_DB_SOCKET')) {
            $params['unix_socket'] = getenv('PCP_TEST_DB_SOCKET');
        } else {
            $params['host'] = getenv('PCP_TEST_DB_HOST') ?: '127.0.0.1';
            $params['port'] = (int) (getenv('PCP_TEST_DB_PORT') ?: 3306);
        }
        $this->db = DriverManager::getConnection($params);
        $this->schema();
        $this->requests = new RequestStack();
        $this->request  = Request::create('https://shop.example/checkout/order', 'POST');
        $this->request->setSession(new Session(new MockArraySessionStorage()));
        $this->requests->push($this->request);
        $system = $this->createMock(SystemConfigService::class);
        $system->method('get')->willReturnCallback(
            fn (string $key): mixed => PluginConfigFactory::CONFIG_DOMAIN === $key ? [
                'active'        => true,
                'merchantId'    => 'merchant-test',
                'testApiKey'    => 'test-key',
                'testApiSecret' => self::SECRET,
            ] + $this->configValues : $this->configValues[substr($key, strlen(PluginConfigFactory::CONFIG_DOMAIN) + 1)] ?? null,
        );
        $this->config  = new PluginConfigFactory($system, $this->requests);
        $this->profile = new PaymentProfileEntity();
        $this->profile->setId(Uuid::randomHex());
        $this->profile->setPaymentMethodId(self::METHOD);
        $this->profile->setTechnicalName('pcp_paypal_v2');
        $repository = $this->createMock(EntityRepository::class);
        $repository->method('search')->willReturnCallback(
            fn (Criteria $criteria, Context $context): EntitySearchResult => new EntitySearchResult(
                PaymentProfileDefinition::ENTITY_NAME,
                1,
                new EntityCollection([ $this->profile ]),
                null,
                $criteria,
                $context,
            ),
        );
        $this->settings = new PaymentSettings(
            new PaymentProfileResolver(
                $repository,
                $this->config,
                \PayoneCommercePlatform\Shopware6\Tests\Unit\PaymentHandlerFactory::registry(),
                \PayoneCommercePlatform\Shopware6\Tests\Unit\PaymentHandlerFactory::denormalizers(),
            ),
            $this->config,
            $system,
        );
        $this->transaction = $this->fixtureOrder();
        $transactions      = $this->createMock(EntityRepository::class);
        $transactions->method('search')->willReturnCallback(
            fn (Criteria $criteria, Context $context): EntitySearchResult => new EntitySearchResult(
                'order_transaction',
                1,
                new EntityCollection([ $this->transaction ]),
                null,
                $criteria,
                $context,
            ),
        );
        $json = \PayoneCommercePlatform\Shopware6\Tests\Unit\JsonSerializerFactory::create();
        $this->operations = new OperationStore($this->db, $json);
        $this->queue = new AftersalesQueueStore($this->db, $json);
        $this->store = new TransactionStore(
            $this->db,
            $json,
            $this->operations,
        );
        $this->deliveryRepository = $this->orderDeliveryRepository();
        $registry = $this->createMock(StateMachineRegistry::class);
        $registry->method('transition')->willReturnCallback(
            function (Transition $transition): StateMachineStateCollection {
                $next = [
                    'process'          => 'in_progress',
                    'authorize'        => 'authorized',
                    'paid'             => 'paid',
                    'paid_partially'   => 'paid_partially',
                    'refund'           => 'refunded',
                    'refund_partially' => 'refunded_partially',
                    'cancel'           => 'cancelled',
                    'chargeback'       => 'chargeback',
                    'reopen'           => 'open',
                    'fail'             => 'failed',
                ][$transition->getTransitionName()];
                $this->transitions[] = $transition->getTransitionName();
                $this->db->update(
                    'order_transaction',
                    [ 'state_id' => $this->stateIds[$next] ],
                    [ 'id' => Uuid::fromHexToBytes($transition->getEntityId()) ],
                );

                return new StateMachineStateCollection();
            },
        );
        $logger       = new NullLogger();
        $this->states = new TransactionStateSynchronizer(
            $this->db,
            $registry,
            $this->settings,
            $logger,
            $this->store,
        );
        $this->cases      = $this->createMock(CommerceCaseGatewayInterface::class);
        $this->checkouts  = $this->createMock(CheckoutGatewayInterface::class);
        $this->orders     = $this->createMock(OrderManagementGatewayInterface::class);
        $this->executions = $this->createMock(PaymentExecutionGatewayInterface::class);
        $gateways         = $this->createMock(PayoneGatewayFactoryInterface::class);
        $gateways->method('forCredentials')->willReturnSelf();
        $gateways->method('commerceCase')->willReturn($this->cases);
        $gateways->method('checkout')->willReturn($this->checkouts);
        $gateways->method('orderManagement')->willReturn($this->orders);
        $gateways->method('paymentExecution')->willReturn($this->executions);
        $this->guard = new StorefrontGuard();
        $gatewayProvider = new PaymentGatewayProvider($this->settings, $gateways);
        $operationReconciler = new OperationReconciler($this->operations);
        $pickupSynchronizer = new PickupStateSynchronizer(
            $this->deliveryRepository,
            $this->settings,
            $registry,
        );
        $checkoutSynchronizer = new CheckoutSynchronizer(
            $this->store,
            $this->operations,
            new ApiAudit($logger, new SensitiveDataSanitizer()),
            $gatewayProvider,
            $this->states,
            $pickupSynchronizer,
            $operationReconciler,
        );
        $this->payments = new PaymentOrchestrator(
            $this->store,
            new OrderSnapshotBuilder($transactions),
            $this->settings,
            $gatewayProvider,
            $checkoutSynchronizer,
            new ApiAudit($logger, new SensitiveDataSanitizer()),
            $this->states,
            $this->guard,
            $this->router(),
        );
    }

    private function router(): RouterInterface
    {
        $routes = new RouteCollection();
        $routes->add('frontend.pcp.return', new Route('/pcp/return/{token}'));
        $router = $this->createStub(RouterInterface::class);
        $router->method('generate')->willReturnCallback(
            fn (string $name, array $parameters = [], int $type = UrlGenerator::ABSOLUTE_PATH): string => (new UrlGenerator(
                $routes,
                (new RequestContext())->fromRequest($this->request),
            ))->generate($name, $parameters, $type),
        );

        return $router;
    }

    protected function tearDown(): void
    {
        if (isset($this->db)) {
            $this->db->close();
        }
    }

    private function schema(): void
    {
        foreach ([
            'payone_commerce_platform_aftersales_queue',
            'payone_commerce_platform_operation',
            'payone_commerce_platform_webhook',
            'payone_commerce_platform_transaction',
            'payone_commerce_platform_payment_profile',
            'payone_commerce_platform_log',
            'order_delivery_position',
            'order_delivery',
            'order_transaction',
            'order',
            'payment_method',
            'sales_channel',
            'system_config',
            'state_machine_transition',
            'state_machine_state',
            'state_machine',
        ] as $table) {
            $this->db->executeStatement('DROP TABLE IF EXISTS `' . $table . '`');
        }

        foreach ([ 'payment_method', 'sales_channel' ] as $table) {
            $this->db->executeStatement('CREATE TABLE `' . $table . '` (id BINARY(16) PRIMARY KEY) ENGINE=InnoDB');
        }
        $this->db->executeStatement(
            'CREATE TABLE `order` (id BINARY(16), version_id BINARY(16), PRIMARY KEY(id, version_id)) ENGINE=InnoDB',
        );
        $this->db->executeStatement(
            'CREATE TABLE order_transaction (id BINARY(16), version_id BINARY(16), state_id BINARY(16), PRIMARY KEY(id, version_id)) ENGINE=InnoDB',
        );
        $this->db->executeStatement(
            'CREATE TABLE system_config (id BINARY(16) PRIMARY KEY, sales_channel_id BINARY(16) NULL, configuration_key VARCHAR(255), configuration_value JSON) ENGINE=InnoDB',
        );
        $this->db->executeStatement(
            'CREATE TABLE state_machine (id BINARY(16) PRIMARY KEY, technical_name VARCHAR(100)) ENGINE=InnoDB',
        );
        $this->db->executeStatement(
            'CREATE TABLE state_machine_state (id BINARY(16) PRIMARY KEY, technical_name VARCHAR(100)) ENGINE=InnoDB',
        );
        $this->db->executeStatement(
            'CREATE TABLE state_machine_transition (id BINARY(16) PRIMARY KEY, state_machine_id BINARY(16), from_state_id BINARY(16), to_state_id BINARY(16), action_name VARCHAR(100)) ENGINE=InnoDB',
        );
        $this->db->executeStatement(
            'CREATE TABLE order_delivery (id BINARY(16), version_id BINARY(16), order_id BINARY(16), shipping_method_id BINARY(16), state_id BINARY(16), PRIMARY KEY(id, version_id)) ENGINE=InnoDB',
        );
        $this->db->executeStatement(
            'CREATE TABLE order_delivery_position (id BINARY(16), version_id BINARY(16), order_delivery_id BINARY(16), order_line_item_id BINARY(16), quantity INT, PRIMARY KEY(id, version_id)) ENGINE=InnoDB',
        );
        (new Migration1785159649InitialRelease())->update($this->db);
        $this->stateIds    = [];
        $this->transitions = [];
        $machine        = Uuid::randomBytes();
        $this->db->insert(
            'state_machine',
            [ 'id' => $machine, 'technical_name' => 'order_transaction.state' ],
        );

        foreach ([
            'open',
            'in_progress',
            'authorized',
            'paid',
            'paid_partially',
            'refunded',
            'refunded_partially',
            'cancelled',
            'failed',
            'chargeback',
            'unconfirmed',
            'reminded',
            'shipped',
            'shipped_partially',
            'returned',
            'returned_partially',
        ] as $state) {
            $this->stateIds[$state] = Uuid::randomBytes();
            $this->db->insert(
                'state_machine_state',
                [ 'id' => $this->stateIds[$state], 'technical_name' => $state ],
            );
        }

        // The order_transaction transitions of Shopware 6.7, as the core migrations create them.
        foreach ([
            [ 'authorized', 'cancel', 'cancelled' ],
            [ 'authorized', 'fail', 'failed' ],
            [ 'authorized', 'paid', 'paid' ],
            [ 'authorized', 'paid_partially', 'paid_partially' ],
            [ 'cancelled', 'paid', 'paid' ],
            [ 'cancelled', 'process_unconfirmed', 'unconfirmed' ],
            [ 'cancelled', 'refund', 'refunded' ],
            [ 'cancelled', 'refund_partially', 'refunded_partially' ],
            [ 'cancelled', 'reopen', 'open' ],
            [ 'chargeback', 'cancel', 'cancelled' ],
            [ 'chargeback', 'paid', 'paid' ],
            [ 'chargeback', 'paid_partially', 'paid_partially' ],
            [ 'failed', 'fail', 'failed' ],
            [ 'failed', 'paid', 'paid' ],
            [ 'failed', 'paid_partially', 'paid_partially' ],
            [ 'failed', 'process', 'in_progress' ],
            [ 'failed', 'process_unconfirmed', 'unconfirmed' ],
            [ 'failed', 'reopen', 'open' ],
            [ 'in_progress', 'authorize', 'authorized' ],
            [ 'in_progress', 'cancel', 'cancelled' ],
            [ 'in_progress', 'fail', 'failed' ],
            [ 'in_progress', 'paid', 'paid' ],
            [ 'in_progress', 'paid_partially', 'paid_partially' ],
            [ 'in_progress', 'reopen', 'open' ],
            [ 'open', 'authorize', 'authorized' ],
            [ 'open', 'cancel', 'cancelled' ],
            [ 'open', 'fail', 'failed' ],
            [ 'open', 'paid', 'paid' ],
            [ 'open', 'paid_partially', 'paid_partially' ],
            [ 'open', 'process', 'in_progress' ],
            [ 'open', 'process_unconfirmed', 'unconfirmed' ],
            [ 'open', 'remind', 'reminded' ],
            [ 'paid', 'cancel', 'cancelled' ],
            [ 'paid', 'chargeback', 'chargeback' ],
            [ 'paid', 'refund', 'refunded' ],
            [ 'paid', 'refund_partially', 'refunded_partially' ],
            [ 'paid', 'reopen', 'open' ],
            [ 'paid_partially', 'cancel', 'cancelled' ],
            [ 'paid_partially', 'chargeback', 'chargeback' ],
            [ 'paid_partially', 'paid', 'paid' ],
            [ 'paid_partially', 'process', 'in_progress' ],
            [ 'paid_partially', 'process_unconfirmed', 'unconfirmed' ],
            [ 'paid_partially', 'refund', 'refunded' ],
            [ 'paid_partially', 'refund_partially', 'refunded_partially' ],
            [ 'paid_partially', 'remind', 'reminded' ],
            [ 'paid_partially', 'reopen', 'open' ],
            [ 'refunded_partially', 'cancel', 'cancelled' ],
            [ 'refunded_partially', 'refund', 'refunded' ],
            [ 'refunded_partially', 'reopen', 'open' ],
            [ 'reminded', 'authorize', 'authorized' ],
            [ 'reminded', 'cancel', 'cancelled' ],
            [ 'reminded', 'paid', 'paid' ],
            [ 'reminded', 'paid_partially', 'paid_partially' ],
            [ 'reminded', 'process', 'in_progress' ],
            [ 'reminded', 'process_unconfirmed', 'unconfirmed' ],
            [ 'reminded', 'reopen', 'open' ],
            [ 'unconfirmed', 'authorize', 'authorized' ],
            [ 'unconfirmed', 'cancel', 'cancelled' ],
            [ 'unconfirmed', 'fail', 'failed' ],
            [ 'unconfirmed', 'paid', 'paid' ],
            [ 'unconfirmed', 'paid_partially', 'paid_partially' ],
            [ 'unconfirmed', 'reopen', 'open' ],
        ] as [
            $from,
            $action,
            $to,
        ]) {
            $this->db->insert(
                'state_machine_transition',
                [
                    'id'               => Uuid::randomBytes(),
                    'state_machine_id' => $machine,
                    'from_state_id'    => $this->stateIds[$from],
                    'to_state_id'      => $this->stateIds[$to],
                    'action_name'      => $action,
                ],
            );
        }
        $this->db->insert('payment_method', [ 'id' => Uuid::fromHexToBytes(self::METHOD) ]);
        $this->db->insert('sales_channel', [ 'id' => Uuid::fromHexToBytes(self::CHANNEL) ]);
        $this->db->insert(
            '`order`',
            [
                'id'         => Uuid::fromHexToBytes(self::ORDER),
                'version_id' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION),
            ],
        );
        $this->db->insert(
            'order_transaction',
            [
                'id'         => Uuid::fromHexToBytes(self::TX),
                'version_id' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION),
                'state_id'   => $this->stateIds['open'],
            ],
        );
        $this->db->insert(
            'system_config',
            [
                'id'                  => Uuid::randomBytes(),
                'sales_channel_id'    => null,
                'configuration_key'   => 'PayoneCommercePlatform.config.testApiKey',
                'configuration_value' => \PayoneCommercePlatform\Shopware6\Tests\Unit\JsonSerializerFactory::create()->encode([ '_value' => 'test-key' ]),
            ],
        );
    }

    private function fixtureOrder(): OrderTransactionEntity
    {
        $taxes   = new CalculatedTaxCollection();
        $rules   = new TaxRuleCollection();
        $country = new CountryEntity();
        $country->setIso('DE');
        $address = new OrderAddressEntity();
        $address->setFirstName('Test');
        $address->setLastName('Customer');
        $address->setStreet('Teststrasse 1');
        $address->setZipcode('20095');
        $address->setCity('Hamburg');
        $address->setCountry($country);
        $customer = new OrderCustomerEntity();
        $customer->setCustomerId('66666666666666666666666666666666');
        $customer->setEmail('test@example.invalid');
        $item = new OrderLineItemEntity();
        $item->setId(self::ITEM);
        $item->setLabel('Test product');
        $item->setPayload([ 'productNumber' => 'TEST-PRODUCT' ]);
        $item->setQuantity(2);
        $item->setPrice(
            new CalculatedPrice(
                4.99,
                9.98,
                $taxes,
                $rules,
                2,
            ),
        );
        $currency = new CurrencyEntity();
        $currency->setIsoCode('EUR');
        $order = new OrderEntity();
        $order->setId(self::ORDER);
        $order->setVersionId(Defaults::LIVE_VERSION);
        $order->setSalesChannelId(self::CHANNEL);
        $order->setOrderNumber('TEST-1001');
        $order->setCurrency($currency);
        $order->setBillingAddress($address);
        $order->setOrderCustomer($customer);
        $order->setAmountTotal(11.98);
        $order->setShippingTotal(2);
        $order->setShippingCosts(
            new CalculatedPrice(
                2,
                2,
                $taxes,
                $rules,
            ),
        );
        $order->setPrice(
            new CartPrice(
                11.98,
                11.98,
                9.98,
                $taxes,
                $rules,
                'gross',
            ),
        );
        $order->setLineItems(new OrderLineItemCollection([ $item ]));
        $transaction = new OrderTransactionEntity();
        $transaction->setId(self::TX);
        $transaction->setVersionId(Defaults::LIVE_VERSION);
        $transaction->setOrder($order);
        $transaction->setPaymentMethodId(self::METHOD);
        $transaction->setAmount(
            new CalculatedPrice(
                11.98,
                11.98,
                $taxes,
                $rules,
            ),
        );

        return $transaction;
    }

    private function checkout(
        string $status = 'PENDING_PAYMENT',
        int $collected = 0,
        int $refunded = 0,
        string $itemStatus = 'ORDERED',
        array $actions = [ 'ORDER_MANAGEMENT', 'PAYMENT_EXECUTION' ],
        int $amount = 1198,
        array $itemStatuses = [],
        bool $redirect = true,
        string|null $eventType = null,
    ): CheckoutResultDto {
        return new CheckoutResultDto(
            'case-test',
            'checkout-test',
            new MoneyDto($amount, 'EUR'),
            'OPEN',
            $collected > 0 ? 'PAYMENT_COMPLETED' : 'WAITING_FOR_PAYMENT',
            new AmountSummaryDto(
                $amount - $collected - $refunded,
                $collected,
                0,
                $refunded,
                0,
            ),
            [
                new LineItemResultDto(
                    self::ITEM,
                    'remote-item',
                    'TEST-PRODUCT',
                    'Test product',
                    499,
                    2,
                    0,
                    $itemStatuses ?: [ [ 'status' => $itemStatus, 'quantity' => 2 ] ],
                ),
                new LineItemResultDto(
                    'shipping',
                    'remote-shipping',
                    null,
                    'Shipping',
                    200,
                    1,
                    0,
                    [ [ 'status' => $itemStatus, 'quantity' => 1 ] ],
                ),
            ],
            null === $eventType ? [] : [
                new PaymentExecutionResultDto(
                    'execution-test',
                    'payment-test',
                    null,
                    'ECOMMERCE',
                    null,
                    null,
                    events: [ new PaymentEventDto(null, null, $eventType, new MoneyDto($amount, 'EUR'), $status, null, null, null) ],
                ),
            ],
            $actions,
            new PaymentResultDto(
                'execution-test',
                'payment-test',
                $status,
                null,
                $collected > 0 || !$redirect ? null : new MerchantActionDto('REDIRECT', 'https://payments.example/continue'),
                null,
            ),
            null,
        );
    }

    private function enqueue(
        string $id,
        string $operation,
        array $selection,
    ): void {
        $this->db->insert(
            'payone_commerce_platform_aftersales_queue',
            [
                'id'                   => $id,
                'order_transaction_id' => Uuid::fromHexToBytes(self::TX),
                'operation'            => $operation,
                'selection'            => \PayoneCommercePlatform\Shopware6\Tests\Unit\JsonSerializerFactory::create()->encode($selection),
                'next_attempt_at'      => TransactionStore::now(),
                'created_at'           => TransactionStore::now(),
            ],
        );
    }

    private function discountCheckout(string $status): CheckoutResultDto
    {
        $paid = 'DELIVERED' === $status;

        return new CheckoutResultDto(
            'case-test',
            'checkout-test',
            new MoneyDto(1198, 'EUR'),
            $paid ? 'BILLED' : 'OPEN',
            $paid ? 'PAYMENT_COMPLETED' : 'PAYMENT_NOT_COMPLETED',
            new AmountSummaryDto(
                $paid ? 0 : 1198,
                $paid ? 1198 : 0,
                0,
                0,
                0,
            ),
            [
                new LineItemResultDto(
                    self::ITEM,
                    'remote-item',
                    'TEST-PRODUCT',
                    'Test product',
                    599,
                    2,
                    0,
                    [ [ 'status' => $status, 'quantity' => 2 ] ],
                    \PayoneCommercePlatform\Shopware6\Core\Payone\Enum\ProductType::Goods,
                ),
                new LineItemResultDto(
                    'shipping',
                    'remote-shipping',
                    null,
                    'Shipping',
                    200,
                    1,
                    0,
                    [ [ 'status' => $status, 'quantity' => 1 ] ],
                    \PayoneCommercePlatform\Shopware6\Core\Payone\Enum\ProductType::Shipment,
                ),
                new LineItemResultDto(
                    'discount',
                    'remote-discount',
                    null,
                    'Voucher',
                    200,
                    1,
                    0,
                    [ [ 'status' => $status, 'quantity' => 1 ] ],
                    \PayoneCommercePlatform\Shopware6\Core\Payone\Enum\ProductType::Discount,
                ),
            ],
            [],
            [ 'ORDER_MANAGEMENT', 'PAYMENT_EXECUTION' ],
            new PaymentResultDto(
                'execution-test',
                'payment-test',
                $paid ? 'CAPTURED' : 'PENDING_CAPTURE',
                null,
                null,
                null,
            ),
            null,
        );
    }

    private function delivery(): string
    {
        $id                                            = Uuid::randomHex();
        $method                                        = Uuid::randomHex();
        $this->configValues['pickupShippingMethodIds'] = [ $method ];
        $this->db->insert(
            'order_delivery',
            [
                'id'                 => Uuid::fromHexToBytes($id),
                'version_id'         => Uuid::fromHexToBytes(Defaults::LIVE_VERSION),
                'order_id'           => Uuid::fromHexToBytes(self::ORDER),
                'shipping_method_id' => Uuid::fromHexToBytes($method),
                'state_id'           => $this->stateIds['open'],
            ],
        );
        $this->db->insert(
            'order_delivery_position',
            [
                'id'                 => Uuid::randomBytes(),
                'version_id'         => Uuid::fromHexToBytes(Defaults::LIVE_VERSION),
                'order_delivery_id'  => Uuid::fromHexToBytes($id),
                'order_line_item_id' => Uuid::fromHexToBytes(self::ITEM),
                'quantity'           => 2,
            ],
        );

        return $id;
    }

    private function assertPickupActions(array $snapshot, array $expected): void
    {
        $registry   = $this->createMock(StateMachineRegistry::class);
        $actions    = [];
        $subscriber = new \PayoneCommercePlatform\Shopware6\Subscriber\AftersalesSubscriber(
            $this->store,
            $this->queue,
            new DeliveryAftersalesResolver($this->deliveryRepository),
            $this->settings,
        );
        $registry->method('transition')->willReturnCallback(
            function (Transition $transition, Context $context) use (&$actions, $subscriber): StateMachineStateCollection {
                self::assertSame('order_delivery', $transition->getEntityName());
                self::assertTrue($context->hasExtension('pcp_remote_sync'));
                $actions[] = $transition->getTransitionName();
                $to        = [
                    'ship'             => 'shipped',
                    'ship_partially'   => 'shipped_partially',
                    'return'           => 'returned',
                    'return_partially' => 'returned_partially',
                ][$transition->getTransitionName()];
                $subscriber->transition(
                    $this->deliveryEvent(
                        $transition->getEntityId(),
                        $to,
                        $context,
                    ),
                );

                return new StateMachineStateCollection();
            },
        );
        $context = Context::createDefaultContext();
        (new PickupStateSynchronizer(
            $this->deliveryRepository,
            $this->settings,
            $registry,
        ))->apply(
            $this->store->get(self::TX),
            $snapshot,
            $context,
        );
        self::assertSame($expected, $actions);
        self::assertFalse($context->hasExtension('pcp_remote_sync'));
    }

    private function orderDeliveryRepository(): EntityRepository
    {
        $repository = $this->createMock(EntityRepository::class);
        $repository->method('search')->willReturnCallback(
            function (Criteria $criteria, Context $context): EntitySearchResult {
                $rows = $this->db->fetchAllAssociative(
                    'SELECT d.id, d.order_id, d.shipping_method_id, s.technical_name
                     FROM order_delivery d
                     JOIN state_machine_state s ON s.id = d.state_id
                     WHERE d.version_id = ?',
                    [ Uuid::fromHexToBytes(Defaults::LIVE_VERSION) ],
                );
                $deliveries = [];

                foreach ($rows as $row) {
                    $deliveryId = Uuid::fromBytesToHex((string) $row['id']);
                    $delivery = new OrderDeliveryEntity();
                    $delivery->setId($deliveryId);
                    $delivery->setOrderId(Uuid::fromBytesToHex((string) $row['order_id']));
                    $delivery->setShippingMethodId(Uuid::fromBytesToHex((string) $row['shipping_method_id']));
                    $state = new StateMachineStateEntity();
                    $state->setTechnicalName((string) $row['technical_name']);
                    $delivery->setStateMachineState($state);
                    $positions = [];

                    foreach ($this->db->fetchAllAssociative(
                        'SELECT id, order_line_item_id, quantity
                         FROM order_delivery_position
                         WHERE order_delivery_id = ? AND version_id = ?',
                        [
                            $row['id'],
                            Uuid::fromHexToBytes(Defaults::LIVE_VERSION),
                        ],
                    ) as $positionRow) {
                        $position = new OrderDeliveryPositionEntity();
                        $position->setId(Uuid::fromBytesToHex((string) $positionRow['id']));
                        $position->setOrderLineItemId(Uuid::fromBytesToHex((string) $positionRow['order_line_item_id']));
                        $position->setQuantity((int) $positionRow['quantity']);
                        $positions[] = $position;
                    }

                    $delivery->setPositions(new OrderDeliveryPositionCollection($positions));
                    $deliveries[] = $delivery;
                }

                return new EntitySearchResult(
                    'order_delivery',
                    count($deliveries),
                    new EntityCollection($deliveries),
                    null,
                    $criteria,
                    $context,
                );
            },
        );

        return $repository;
    }

    private function deliveryEvent(
        string $id,
        string $to,
        Context $context,
    ): \Shopware\Core\System\StateMachine\Event\StateMachineTransitionEvent {
        $fromState = new \Shopware\Core\System\StateMachine\Aggregation\StateMachineState\StateMachineStateEntity();
        $fromState->setTechnicalName('open');
        $toState = new \Shopware\Core\System\StateMachine\Aggregation\StateMachineState\StateMachineStateEntity();
        $toState->setTechnicalName($to);

        return new \Shopware\Core\System\StateMachine\Event\StateMachineTransitionEvent(
            'order_delivery',
            $id,
            $fromState,
            $toState,
            $context,
        );
    }

    private function caseResult(): CommerceCaseResultDto
    {
        return new CommerceCaseResultDto(
            'case-test',
            'sw-' . self::TX,
            null,
            [ $this->checkout() ],
            null,
        );
    }

    private function recordData(string $method = 'pcp_paypal_v2'): array
    {
        return [
            'order_id'          => self::ORDER,
            'sales_channel_id'  => self::CHANNEL,
            'payment_method_id' => self::METHOD,
            'merchant_id'       => 'merchant-test',
            'environment'       => 'test',
            'technical_name'    => $method,
            'amount'            => 1198,
            'currency'          => 'EUR',
        ];
    }

    private function mapped(string $method = 'pcp_paypal_v2'): void
    {
        $this->store->ensure(self::TX, $this->recordData($method));
        $this->store->update(
            self::TX,
            [
                'state'            => 'pending',
                'commerce_case_id' => 'case-test',
                'checkout_id'      => 'checkout-test',
                'snapshot'         => CheckoutSnapshot::fromDto($this->checkout()),
            ],
        );
    }

    private function pay(string $returnUrl = 'https://shop.example/return'): ?string
    {
        return $this->payments->pay(
            self::TX,
            $returnUrl,
            [
                'csrf' => $this->guard->token(
                    $this->request,
                    self::CHANNEL,
                    self::METHOD,
                ),
            ],
            $this->request,
            Context::createDefaultContext(),
            \PayoneCommercePlatform\Shopware6\Tests\Unit\PaymentHandlerFactory::create($this->profile->getTechnicalName()),
        );
    }

    private function handlerServices(LoggerInterface $logger = new NullLogger()): PaymentHandlerServices
    {
        return new PaymentHandlerServices($this->payments, $this->settings, $this->guard, $this->requests, $logger);
    }

    private function coreState(): string
    {
        return $this->db->fetchOne(
            'SELECT s.technical_name FROM order_transaction t JOIN state_machine_state s ON s.id = t.state_id WHERE t.id = ?',
            [ Uuid::fromHexToBytes(self::TX) ],
        );
    }

    private function timeout(): PayoneCommunicationException
    {
        return new PayoneCommunicationException(
            'Simulated timeout',
            0,
            '/commerce-cases',
            'POST',
        );
    }

    private function aftersales(): AftersalesService
    {
        return new AftersalesService(
            $this->store,
            $this->operations,
            $this->payments,
            new \PayoneCommercePlatform\Shopware6\Integration\Aftersales\AftersalesOperationFactory(
                new \PayoneCommercePlatform\Shopware6\Integration\Aftersales\AftersalesItemSelector(),
                \PayoneCommercePlatform\Shopware6\Tests\Unit\PaymentHandlerFactory::registry(),
            ),
            new ApiAudit(new NullLogger(), new SensitiveDataSanitizer()),
            \PayoneCommercePlatform\Shopware6\Tests\Unit\JsonSerializerFactory::create(),
        );
    }

    private function webhooks(LoggerInterface $logger = new NullLogger()): WebhookProcessor
    {
        return new WebhookProcessor(
            new WebhookKeyResolver($this->db, $this->config),
            new WebhookSignature(),
            $this->store,
            $this->db,
            $this->payments,
            $logger,
            new SensitiveDataSanitizer(),
            \PayoneCommercePlatform\Shopware6\Tests\Unit\JsonSerializerFactory::create(),
        );
    }

    private function signature(string $body): string
    {
        return base64_encode(
            hash_hmac(
                'sha256',
                $body,
                self::SECRET,
                true,
            ),
        );
    }

    private function event(
        string $id,
        string $created,
        int $collected,
    ): string {
        return \PayoneCommercePlatform\Shopware6\Tests\Unit\JsonSerializerFactory::create()->encode(
            [
                'id'           => $id,
                'merchantId'   => 'merchant-test',
                'created'      => $created,
                'type'         => 'checkout.paymentCompleted',
                'commerceCase' => [ 'id' => 'case-test' ],
                'checkout'     => [
                    'id'           => 'checkout-test',
                    'statusOutput' => [
                        'paymentStatus'   => $collected ? 'PAYMENT_COMPLETED' : 'WAITING_FOR_PAYMENT',
                        'collectedAmount' => $collected,
                        'refundedAmount'  => 0,
                    ],
                ],
            ],
        );
    }

    private function assertThrows(
        callable $callback,
        string $class,
        ?int $code = null,
    ): void {
        try {
            $callback();
        } catch (\Throwable $error) {
            self::assertInstanceOf($class, $error);

            if (null !== $code) {
                self::assertSame($code, $error->getCode());
            }

            return;
        }
        self::fail('Expected ' . $class . ' to be thrown.');
    }
}
