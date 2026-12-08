<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Integration\Payment;

use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\PaymentMethod\PaymentMethodDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Enum\Environment;
use PayoneCommercePlatform\Shopware6\Integration\Persistence\TransactionStore;
use PayoneCommercePlatform\Shopware6\Struct\PaymentProfileConfigStruct;
use Shopware\Core\Checkout\Cart\Cart;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Checkout\Payment\Cart\PaymentHandler\AbstractPaymentHandler;
use Shopware\Core\Checkout\Payment\Cart\PaymentHandler\PaymentHandlerType;
use Shopware\Core\Checkout\Payment\Cart\PaymentTransactionStruct;
use Shopware\Core\Checkout\Payment\PaymentException;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Struct\Struct;
use Shopware\Core\Framework\Validation\DataBag\RequestDataBag;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * Base of every PCP payment handler. The payment flow (validation, CSRF, payment, finalization) is the same for
 * all providers and lives here; a provider's handler only adds what is specific to it: the form fields it reads,
 * how it validates them and the PAYONE payment method it builds from them.
 *
 * @psalm-import-type TransactionRecord from TransactionStore
 */
abstract class AbstractPcpPaymentHandler extends AbstractPaymentHandler
{
    public function __construct(
        private readonly PaymentHandlerServices $services,
    ) {
    }

    /**
     * Builds the PAYONE payment method for the checkout. Implementations validate the input here as well.
     */
    abstract public function buildPaymentMethod(PaymentMethodContext $context): PaymentMethodDto;

    /**
     * Checks the customer's input before Shopware places the order.
     *
     * @param array<string, string> $input the fields from inputFields()
     */
    public function validateInput(array $input, PaymentProfileConfigStruct $profile): void
    {
    }

    /**
     * Provider options for the storefront payment script, added to the general checkout options.
     * Everything returned here is sent to the browser, so only public presentation or SDK values belong here.
     *
     * @return array<string, mixed>
     */
    public function storefrontOptions(PaymentProfileConfigStruct $profile): array
    {
        return [];
    }

    /**
     * Twig partials of the provider's fields in the storefront payment form, rendered in this order.
     *
     * @return list<string>
     */
    public function storefrontFormTemplates(): array
    {
        return [];
    }

    /**
     * Twig partial rendered next to the order submit button, e.g. a wallet button.
     */
    public function storefrontSubmitTemplate(): string|null
    {
        return null;
    }

    /**
     * Values for the submit template (see storefrontSubmitTemplate()) that depend on the environment or currency,
     * e.g. an SDK URL. Like storefrontOptions(), everything returned here is public.
     *
     * @return array<string, mixed>
     */
    public function storefrontSubmitOptions(
        PaymentProfileConfigStruct $profile,
        Environment $environment,
        string $currency,
    ): array {
        return [];
    }

    /**
     * Checks the order itself right before PAYONE is called. The checkout gateway decides with the customer's
     * current addresses, which on the order edit page can differ from the addresses of the order.
     *
     * @throws PaymentInputException when the payment method is not available for this order
     */
    public function assertAvailableFor(OrderEntity $order, PaymentProfileConfigStruct $profile): void
    {
    }

    /**
     * True when the customer approves the created payment on a page of the shop (e.g. the PayPal button of the
     * PayPal JavaScript SDK flow) instead of being redirected to the URL PAYONE returns.
     */
    public function approvesInStorefront(PaymentMethodDto $method): bool
    {
        return false;
    }

    #[\Override]
    public function supports(
        PaymentHandlerType $type,
        string $paymentMethodId,
        Context $context,
    ): bool {
        return false;
    }

    #[\Override]
    public function validate(
        Cart $cart,
        RequestDataBag $dataBag,
        SalesChannelContext $context,
    ): Struct|null {
        try {
            $request = $this->services->requests->getCurrentRequest() ?? throw new \RuntimeException('Missing payment request.');
            $profile = $this->services->settings->profile(
                $context->getPaymentMethod()->getId(),
                $context->getSalesChannelId(),
                $context->getContext(),
            );
            $input = PaymentInput::fromArray($dataBag->all('pcpPayment'), $this->inputFields());
            $this->services->guard->verify(
                $request,
                $context->getSalesChannelId(),
                $context->getPaymentMethod()->getId(),
                $input['csrf'] ?? null,
            );
            $this->validateInput($input, $profile);
            $this->services->settings->credentials(
                $profile,
                $this->services->settings->environment($context->getSalesChannelId()),
            );

            // Shopware serializes validate() results to order_transaction.validation_data.
            // Payment credentials must remain in this request only.
            return null;
        } catch (\Throwable $error) {
            // Invalid customer input is expected behaviour; configuration and security problems remain errors.
            $this->logFailure('PAYONE payment validation failed.', $error, [
                'payment_method_id' => $context->getPaymentMethod()->getId(),
                'sales_channel_id'  => $context->getSalesChannelId(),
            ], $error instanceof PaymentInputException);

            // Not passed on as previous: Shopware logs the chain unsanitized, and PAYONE may repeat customer data.
            throw PaymentException::validatePreparedPaymentInterrupted('Please check the payment details and try again.');
        }
    }

    #[\Override]
    public function pay(
        Request $request,
        PaymentTransactionStruct $transaction,
        Context $context,
        Struct|null $validateStruct,
    ): RedirectResponse|null {
        try {
            $input    = PaymentInput::fromArray($request->getPayload()->all('pcpPayment'), $this->inputFields());
            $redirect = $this->services->payments->pay(
                $transaction->getOrderTransactionId(),
                $transaction->getReturnUrl() ?? throw new \RuntimeException('Missing payment return URL.'),
                $input,
                $request,
                $context,
                $this,
            );

            if (null !== $redirect && '' !== $redirect) {
                return new RedirectResponse($redirect);
            }
            // No redirect (e.g. SEPA direct debit): the payment is already decided and finalized here.
            $record = $this->services->payments->finalize($transaction->getOrderTransactionId(), $context);
        } catch (\Throwable $error) {
            $pending = $this->services->payments->isPendingOrSettled($transaction->getOrderTransactionId());
            $this->logFailure(
                $pending ? 'PAYONE payment failed, transaction remains pending.' : 'PAYONE payment failed.',
                $error,
                [ 'order_transaction_id' => $transaction->getOrderTransactionId() ],
                $pending || $error instanceof PaymentInputException,
            );

            if ($pending) {
                $this->services->payments->closeReturnWindow($transaction->getOrderTransactionId());

                return null;
            }

            throw PaymentException::asyncProcessInterrupted(
                $transaction->getOrderTransactionId(),
                'The payment could not be completed. Please check its status before trying again.',
            );
        }
        $this->assertNotRejected(
            $record,
            $transaction->getOrderTransactionId(),
            'The payment could not be completed. Please check its status before trying again.',
        );
        // Without a redirect Shopware never calls finalize(), so nobody returns through the window opened for this
        // attempt. Left open, a later rejection would only reach the order when the window ends.
        $this->services->payments->closeReturnWindow($transaction->getOrderTransactionId());

        return null;
    }

    #[\Override]
    public function finalize(
        Request $request,
        PaymentTransactionStruct $transaction,
        Context $context,
    ): void {
        try {
            $record = $this->services->payments->finalize($transaction->getOrderTransactionId(), $context);
        } catch (\Throwable $error) {
            $pending = $this->services->payments->isPendingOrSettled($transaction->getOrderTransactionId());
            $this->logFailure(
                $pending ? 'PAYONE payment finalization failed, transaction remains pending.' : 'PAYONE payment finalization failed.',
                $error,
                [ 'order_transaction_id' => $transaction->getOrderTransactionId() ],
                $pending,
            );

            if ($pending) {
                $this->services->payments->closeReturnWindow($transaction->getOrderTransactionId());

                return;
            }

            throw PaymentException::asyncProcessInterrupted(
                $transaction->getOrderTransactionId(),
                'The payment has not been confirmed. Please check its status.',
            );
        }

        $this->assertNotRejected(
            $record,
            $transaction->getOrderTransactionId(),
            'The payment has not been confirmed. Please check its status.',
        );
        // Shopware leaves the transaction state alone from here on; a later rejection must come from sync.
        // On the throwing paths above the window stays open, because Shopware fails the transaction itself.
        $this->services->payments->closeReturnWindow($transaction->getOrderTransactionId());
    }

    /**
     * The fields of the storefront payment form this handler reads, besides the CSRF token.
     *
     * @return list<string>
     */
    protected function inputFields(): array
    {
        return [];
    }

    /**
     * Throwing lets Shopware set the transaction to failed and offer another payment method.
     * A rejection (e.g. the customer cancelled at the provider) is an expected outcome, not a plugin error.
     *
     * @param TransactionRecord $record
     */
    private function assertNotRejected(array $record, string $transactionId, string $message): void
    {
        if (!in_array(
            $record['state'],
            [
                'failed',
                'cancelled',
                'rejected',
            ],
            true,
        )) {
            return;
        }
        $this->services->logger->warning(
            'PAYONE payment was rejected.',
            [ 'order_transaction_id' => $transactionId, 'state' => $record['state'] ],
        );

        throw PaymentException::asyncProcessInterrupted($transactionId, $message);
    }

    /**
     * The customer only sees a generic message, so the cause has to be logged here.
     * Expected outcomes only warrant a warning: a pending transaction that webhook or sync will still resolve,
     * or invalid customer input.
     *
     * @param array<string, string> $context
     */
    private function logFailure(string $message, \Throwable $error, array $context, bool $expected = false): void
    {
        $context += [
            'exception_class'   => $error::class,
            'exception_message' => $error->getMessage(),
            'code'              => $error->getCode(),
        ];

        if ($expected) {
            $this->services->logger->warning($message, $context);

            return;
        }
        $this->services->logger->error($message, $context);
    }
}
