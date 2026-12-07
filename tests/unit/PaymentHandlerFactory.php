<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Tests\Unit;

use PayoneCommercePlatform\Shopware6\Integration\Payment\AbstractPcpPaymentHandler;
use PayoneCommercePlatform\Shopware6\Integration\Payment\PaymentHandlerLocator;
use PayoneCommercePlatform\Shopware6\Integration\Payment\PaymentHandlerServices;
use PayoneCommercePlatform\Shopware6\Integration\Payment\PaymentInputValidator;
use PayoneCommercePlatform\Shopware6\PaymentMethod\PcpPaymentMethodRegistry;
use PayoneCommercePlatform\Shopware6\PaymentMethod\PcpPaymentMethodRegistryFactory;
use PayoneCommercePlatform\Shopware6\Provider\ApplePay\PaymentHandler\ApplePayPaymentHandler;
use PayoneCommercePlatform\Shopware6\Provider\ApplePay\Serializer\ApplePayExtraConfigDenormalizer;
use PayoneCommercePlatform\Shopware6\Provider\Card\PaymentHandler\CardPaymentHandler;
use PayoneCommercePlatform\Shopware6\Provider\Card\Serializer\CardExtraConfigDenormalizer;
use PayoneCommercePlatform\Shopware6\Provider\GooglePay\PaymentHandler\GooglePayPaymentHandler;
use PayoneCommercePlatform\Shopware6\Provider\GooglePay\Serializer\GooglePayExtraConfigDenormalizer;
use PayoneCommercePlatform\Shopware6\Provider\Payone\BnplInputValidator;
use PayoneCommercePlatform\Shopware6\Provider\Payone\PaymentHandler\PayoneDebitPaymentHandler;
use PayoneCommercePlatform\Shopware6\Provider\Payone\PaymentHandler\PayoneSecuredDirectDebitPaymentHandler;
use PayoneCommercePlatform\Shopware6\Provider\Payone\PaymentHandler\PayoneSecuredInvoicePaymentHandler;
use PayoneCommercePlatform\Shopware6\Provider\Payone\Serializer\BnplExtraConfigDenormalizer;
use PayoneCommercePlatform\Shopware6\Provider\Payone\Serializer\DebitExtraConfigDenormalizer;
use PayoneCommercePlatform\Shopware6\Provider\PayPal\PaymentHandler\PayPalV2PaymentHandler;
use PayoneCommercePlatform\Shopware6\Provider\PayPal\Serializer\PayPalV2ExtraConfigDenormalizer;
use PayoneCommercePlatform\Shopware6\Provider\Wero\PaymentHandler\WeroPaymentHandler;
use PayoneCommercePlatform\Shopware6\Provider\Wero\Serializer\WeroExtraConfigDenormalizer;
use PayoneCommercePlatform\Shopware6\Struct\PaymentProfileConfigStruct;
use PayoneCommercePlatform\Shopware6\Struct\PcpExtraConfigDenormalizerInterface;
use PayoneCommercePlatform\Shopware6\Struct\PcpExtraConfigInterface;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Validator\Validation;

/**
 * Builds the real payment handlers, registry and config denormalizers for tests without a container.
 */
final class PaymentHandlerFactory
{
    /**
     * Without services the handler can only validate and build payment methods, not run the payment flow.
     */
    public static function create(string $technicalName, PaymentHandlerServices|null $services = null): AbstractPcpPaymentHandler
    {
        $services ??= (new \ReflectionClass(PaymentHandlerServices::class))->newInstanceWithoutConstructor();
        $input = new PaymentInputValidator(Validation::createValidator());
        $json  = JsonSerializerFactory::create();
        $class = self::registry()->getByTechnicalName($technicalName)?->getPaymentHandlerClassName()
            ?? throw new \InvalidArgumentException('Unknown payment method ' . $technicalName);

        return match ($class) {
            ApplePayPaymentHandler::class                 => new ApplePayPaymentHandler($services, $input, $json, self::router()),
            CardPaymentHandler::class                     => new CardPaymentHandler($services, $input, self::router(), $json),
            GooglePayPaymentHandler::class                => new GooglePayPaymentHandler($services, $input),
            PayoneDebitPaymentHandler::class              => new PayoneDebitPaymentHandler($services, $input),
            PayoneSecuredDirectDebitPaymentHandler::class => new PayoneSecuredDirectDebitPaymentHandler($services, $input, new BnplInputValidator($input), new \PayoneCommercePlatform\Shopware6\Provider\Payone\BnplAvailability()),
            PayoneSecuredInvoicePaymentHandler::class     => new PayoneSecuredInvoicePaymentHandler($services, new BnplInputValidator($input), new \PayoneCommercePlatform\Shopware6\Provider\Payone\BnplAvailability()),
            PayPalV2PaymentHandler::class                 => new PayPalV2PaymentHandler($services),
            WeroPaymentHandler::class                     => new WeroPaymentHandler($services, new \PayoneCommercePlatform\Shopware6\Provider\Wero\WeroAvailability()),
            default                                       => throw new \LogicException('No test setup for ' . $class),
        };
    }

    /**
     * The locator CheckoutOptions uses, with every payment handler of the registry.
     */
    public static function locator(PaymentHandlerServices|null $services = null): PaymentHandlerLocator
    {
        $handlers = [];

        foreach (self::registry() as $method) {
            $handlers[$method->getPaymentHandlerClassName()] = static fn (): AbstractPcpPaymentHandler => self::create($method::getTechnicalName(), $services);
        }

        return new PaymentHandlerLocator(self::registry(), new ServiceLocator($handlers));
    }

    /**
     * An effective profile config with test credentials and the given extra config.
     */
    public static function profile(string $technicalName, PcpExtraConfigInterface|null $extraConfig): PaymentProfileConfigStruct
    {
        return new PaymentProfileConfigStruct(
            $technicalName,
            true,
            'preauthorization',
            false,
            'merchant-test',
            'live-key',
            'live-secret',
            'test-key',
            'test-secret',
            ...array_fill(0, 15, 'inherit'),
            extraConfig: $extraConfig,
        );
    }

    public static function registry(): PcpPaymentMethodRegistry
    {
        return PcpPaymentMethodRegistryFactory::create(__DIR__ . '/../../src');
    }

    /** @return list<PcpExtraConfigDenormalizerInterface> */
    public static function denormalizers(): array
    {
        return [
            new ApplePayExtraConfigDenormalizer(),
            new BnplExtraConfigDenormalizer(),
            new CardExtraConfigDenormalizer(),
            new DebitExtraConfigDenormalizer(),
            new GooglePayExtraConfigDenormalizer(),
            new PayPalV2ExtraConfigDenormalizer(),
            new WeroExtraConfigDenormalizer(),
        ];
    }

    public static function router(): RouterInterface
    {
        $routes = new RouteCollection();
        $routes->add('frontend.pcp.token', new Route('/pcp/token'));
        $routes->add('frontend.pcp.apple_merchant', new Route('/pcp/apple/merchant'));

        return new class(new UrlGenerator($routes, new RequestContext()), $routes) implements RouterInterface {
            public function __construct(
                private UrlGenerator $generator,
                private RouteCollection $routes,
            ) {
            }

            public function setContext(RequestContext $context): void
            {
                $this->generator->setContext($context);
            }

            public function getContext(): RequestContext
            {
                return $this->generator->getContext();
            }

            public function getRouteCollection(): RouteCollection
            {
                return $this->routes;
            }

            public function generate(string $name, array $parameters = [], int $referenceType = self::ABSOLUTE_PATH): string
            {
                return $this->generator->generate($name, $parameters, $referenceType);
            }

            public function match(string $pathinfo): array
            {
                throw new \LogicException('Not used in tests.');
            }
        };
    }
}
