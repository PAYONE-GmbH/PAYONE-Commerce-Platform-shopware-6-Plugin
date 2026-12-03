<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Integration\Payment;

use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Checkout\CheckoutInputDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\AddressDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\CustomerDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\LineItemDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\MoneyDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\TransactionReferenceDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\PaymentMethod\PaymentMethodDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Enum\BusinessRelation;
use PayoneCommercePlatform\Shopware6\Core\Payone\Enum\ProductType;
use PayoneCommercePlatform\Shopware6\Core\Payone\Request\CommerceCase\CreateCommerceCaseRequest;
use PayoneCommercePlatform\Shopware6\Integration\Serialization\ArrayData;
use Shopware\Core\Checkout\Order\Aggregate\OrderAddress\OrderAddressEntity;
use Shopware\Core\Checkout\Order\Aggregate\OrderTransaction\OrderTransactionCollection;
use Shopware\Core\Checkout\Order\Aggregate\OrderTransaction\OrderTransactionEntity;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;

final readonly class OrderSnapshotBuilder
{
    /** @param EntityRepository<OrderTransactionCollection> $transactions */
    public function __construct(
        private EntityRepository $transactions,
    ) {
    }

    public function load(string $id, Context $context): OrderTransactionEntity
    {
        $criteria = new Criteria([ $id ]);

        foreach ([
            'stateMachineState',
            'order.currency',
            'order.language.locale',
            'order.billingAddress.country',
            'order.orderCustomer.customer',
            'order.lineItems',
            'order.deliveries.shippingOrderAddress.country',
            'order.deliveries.stateMachineState',
        ] as $association) {
            $criteria->addAssociation($association);
        }
        $transaction = $this->transactions->search($criteria, $context)->getEntities()->first();

        if (!$transaction instanceof OrderTransactionEntity || !$transaction->getOrder()) {
            throw new \RuntimeException('Payment order does not exist.');
        }

        return $transaction;
    }

    /** @param array<string, string> $input */
    public function build(
        OrderTransactionEntity $transaction,
        string $merchant,
        string $reference,
        PaymentMethodDto $method,
        array $input,
    ): CreateCommerceCaseRequest {
        $order  = $transaction->getOrder() ?? throw new \RuntimeException('Missing order.');
        $amount = MinorUnits::fromFloat($transaction->getAmount()->getTotalPrice());

        if ($amount <= 0 || $amount !== MinorUnits::fromFloat($order->getAmountTotal())) {
            throw new \InvalidArgumentException('Only complete, positive order payments are supported.');
        }
        $currency        = $order->getCurrency()?->getIsoCode() ?? throw new \RuntimeException('Missing currency.');
        $billing         = $order->getBillingAddress() ?? throw new \RuntimeException('Missing billing address.');
        $orderCustomer   = $order->getOrderCustomer() ?? throw new \RuntimeException('Missing customer.');
        $delivery        = $order->getDeliveries()?->first();
        $customerId      = $orderCustomer->getCustomerId();
        $shippingAddress = $delivery?->getShippingOrderAddress() ?? $billing;
        // A company in the billing address makes it a business customer; an empty field is no company.
        $company  = '' === trim($billing->getCompany() ?? '') ? null : $billing->getCompany();
        $customer = new CustomerDto(
            merchantCustomerId: null !== $customerId ? substr(
                hash('sha256', $customerId),
                0,
                20,
            ) : null,
            billingAddress: $this->address($billing),
            email: $orderCustomer->getEmail(),
            phoneNumber: $billing->getPhoneNumber(),
            firstName: $billing->getFirstName(),
            surname: $billing->getLastName(),
            companyName: $company,
            // PAYONE expects the two-letter ISO 639-1 language code, not a full locale.
            locale: strtolower(substr($order->getLanguage()?->getLocale()?->getCode() ?? 'en-GB', 0, 2)),
            dateOfBirth: isset($input['dateOfBirth']) ? str_replace(
                '-',
                '',
                $input['dateOfBirth'],
            ) : null,
            businessRelation: null === $company ? BusinessRelation::B2C : BusinessRelation::B2B,
        );
        $items = [];
        $sum   = 0;

        foreach ($order->getLineItems() ?? [] as $item) {
            // The order total is the sum of the root line items. Nested items are either already part of their
            // parent's price (containers) or priced at zero (e.g. Pickware product sets), so export roots only.
            if (null !== $item->getParentId() || !$item->getPrice() || $item->getQuantity() <= 0) {
                continue;
            }
            $price = $item->getPrice() ?? throw new \RuntimeException('Missing line item price.');
            $total = MinorUnits::fromFloat($price->getTotalPrice());
            $tax   = MinorUnits::fromFloat($price->getCalculatedTaxes()->getAmount());

            if ('net' === $order->getPrice()->getTaxStatus()) {
                $total += $tax;
            }
            $quantity  = $item->getQuantity();
            $unit      = (int) ($total / $quantity);
            $remainder = $total - $unit * $quantity;
            $payload   = $item->getPayload() ?? [];
            $type      = $total < 0 ? ProductType::Discount : ProductType::Goods;

            if ($quantity > 9999 || abs($unit) > 2147483647) {
                throw new \InvalidArgumentException('Order line exceeds PAYONE quantity or price limits.');
            }
            $items[] = new LineItemDto(
                $item->getId(),
                isset($payload['productNumber']) ? mb_substr(
                    ArrayData::string($payload, 'productNumber'),
                    0,
                    50,
                ) : null,
                mb_substr(
                    $item->getLabel(),
                    0,
                    50,
                ),
                abs($unit),
                $quantity,
                abs($tax),
                type: $type,
            );

            // Keep exact minor units even if a line's total is not divisible by its quantity.
            if (0 !== $remainder) {
                $items[] = new LineItemDto(
                    'round-' . $item->getId(),
                    null,
                    'Line rounding',
                    abs($remainder),
                    1,
                    0,
                    type: $remainder < 0 ? ProductType::Discount : ProductType::HandlingFee,
                );
            }
            $sum += $total;
        }
        $shipping = MinorUnits::fromFloat($order->getShippingTotal());

        if ('net' === $order->getPrice()->getTaxStatus()) {
            $shipping += MinorUnits::fromFloat($order->getShippingCosts()->getCalculatedTaxes()->getAmount());
        }

        if (0 !== $shipping) {
            $items[] = new LineItemDto(
                'shipping',
                null,
                'Shipping',
                abs($shipping),
                1,
                abs(
                    MinorUnits::fromFloat($order->getShippingCosts()->getCalculatedTaxes()->getAmount()),
                ),
                type: $shipping < 0 ? ProductType::Discount : ProductType::Shipment,
            );
            $sum += $shipping;
        }
        $difference = $amount - $sum;

        if (abs($difference) > max(2, count($items))) {
            throw new \InvalidArgumentException('Order lines do not reconcile with the payment amount.');
        }

        if (0 !== $difference) {
            $items[] = new LineItemDto(
                'rounding',
                null,
                'Order rounding',
                abs($difference),
                1,
                0,
                type: $difference < 0 ? ProductType::Discount : ProductType::HandlingFee,
            );
        }

        if ([] === $items) {
            throw new \InvalidArgumentException('Order has no payable items.');
        }

        return new CreateCommerceCaseRequest(
            $merchant,
            $reference,
            $customer,
            new CheckoutInputDto(
                merchantReference: $reference,
                merchantShopReference: $order->getOrderNumber(),
                amount: new MoneyDto($amount, $currency),
                shippingAddress: $this->address($shippingAddress),
                lineItems: $items,
                autoExecuteOrder: true,
                orderReference: new TransactionReferenceDto(
                    substr(
                        $transaction->getId(),
                        0,
                        20,
                    ),
                ),
                paymentMethod: $method,
            ),
        );
    }

    private function address(OrderAddressEntity $address): AddressDto
    {
        $street = $address->getStreet();
        $house  = '';

        if (preg_match(
            '/^(.+?)\s+(\d+[a-zA-Z]?(?:\s*[-\/]\s*\d+[a-zA-Z]?)?)$/u',
            $street,
            $match,
        )) {
            $street = $match[1];
            $house  = $match[2];
        }

        return new AddressDto(
            mb_substr(
                $street,
                0,
                50,
            ),
            mb_substr(
                $house,
                0,
                10,
            ),
            $address->getZipcode() ?? '',
            mb_substr(
                $address->getCity(),
                0,
                40,
            ),
            $address->getCountry()?->getIso() ?? throw new \RuntimeException('Address has no country.'),
            additionalInfo: mb_substr(
                trim(
                    ($address->getAdditionalAddressLine1() ?? '') . ' ' . ($address->getAdditionalAddressLine2() ?? ''),
                ),
                0,
                50,
            ),
            firstName: $address->getFirstName(),
            surname: $address->getLastName(),
        );
    }
}
