<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Tests\Unit;

use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\LineItemDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\PaymentMethod\PaymentMethodDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Enum\ProductType;
use PayoneCommercePlatform\Shopware6\Integration\Payment\OrderSnapshotBuilder;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Checkout\Cart\Price\Struct\CalculatedPrice;
use Shopware\Core\Checkout\Cart\Price\Struct\CartPrice;
use Shopware\Core\Checkout\Cart\Tax\Struct\CalculatedTax;
use Shopware\Core\Checkout\Cart\Tax\Struct\CalculatedTaxCollection;
use Shopware\Core\Checkout\Cart\Tax\Struct\TaxRuleCollection;
use Shopware\Core\Checkout\Order\Aggregate\OrderAddress\OrderAddressEntity;
use Shopware\Core\Checkout\Order\Aggregate\OrderCustomer\OrderCustomerEntity;
use Shopware\Core\Checkout\Order\Aggregate\OrderLineItem\OrderLineItemCollection;
use Shopware\Core\Checkout\Order\Aggregate\OrderLineItem\OrderLineItemEntity;
use Shopware\Core\Checkout\Order\Aggregate\OrderTransaction\OrderTransactionEntity;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\System\Country\CountryEntity;
use Shopware\Core\System\Currency\CurrencyEntity;
use Shopware\Core\System\Language\LanguageEntity;
use Shopware\Core\System\Locale\LocaleEntity;

final class OrderSnapshotBuilderTest extends TestCase
{
    public function testProductSetPricedOnTheParentIsExportedWithItsPrice(): void
    {
        // Pickware product sets carry the price on the parent; the set's components cost 0.00.
        $set = $this->lineItem('set', 'Product set', 495.95);
        $component = $this->lineItem('component', 'Set component', 0.0, 'set');
        $set->setChildren(new OrderLineItemCollection([ $component ]));
        $promotion = $this->lineItem('promotion', 'Promotion 10%', -49.6);

        $request = $this->builder()->build(
            $this->transaction(446.35, [ $set, $component, $promotion ]),
            'merchant',
            'sw-transaction',
            $this->method(),
            [],
        );

        self::assertSame(
            [
                [ 'set', 49595, ProductType::Goods ],
                [ 'promotion', 4960, ProductType::Discount ],
            ],
            $this->exported($request->checkout->lineItems ?? []),
        );
    }

    public function testPlainProductIsExportedUnchanged(): void
    {
        $request = $this->builder()->build(
            $this->transaction(9.98, [ $this->lineItem('product', 'Product', 9.98) ]),
            'merchant',
            'sw-transaction',
            $this->method(),
            [],
        );

        self::assertSame(
            [ [ 'product', 998, ProductType::Goods ] ],
            $this->exported($request->checkout->lineItems ?? []),
        );
    }

    public function testCustomerLocaleIsSentAsTwoLetterLanguageCode(): void
    {
        $transaction = $this->transaction(9.98, [ $this->lineItem('product', 'Product', 9.98) ]);
        $locale      = new LocaleEntity();
        $locale->setCode('de-DE');
        $language = new LanguageEntity();
        $language->setLocale($locale);
        $transaction->getOrder()?->setLanguage($language);

        $request = $this->builder()->build($transaction, 'merchant', 'sw-transaction', $this->method(), []);

        self::assertSame('de', $request->customer->locale);
    }

    private function builder(): OrderSnapshotBuilder
    {
        return new OrderSnapshotBuilder($this->createStub(EntityRepository::class));
    }

    private function method(): PaymentMethodDto
    {
        return $this->createStub(PaymentMethodDto::class);
    }

    /**
     * @param list<LineItemDto> $items
     * @return list<array{string, int, ProductType}>
     */
    private function exported(array $items): array
    {
        return array_map(
            static fn (LineItemDto $item): array => [ $item->localId, $item->unitPrice * $item->quantity, $item->type ],
            $items,
        );
    }

    private function lineItem(string $id, string $label, float $total, string|null $parentId = null): OrderLineItemEntity
    {
        $taxes = new CalculatedTaxCollection([ new CalculatedTax(round($total * 21 / 121, 2), 21.0, $total) ]);
        $item  = new OrderLineItemEntity();
        $item->setId($id);
        if (null !== $parentId) {
            $item->setParentId($parentId);
        }
        $item->setLabel($label);
        $item->setQuantity(1);
        $item->setPrice(new CalculatedPrice($total, $total, $taxes, new TaxRuleCollection()));

        return $item;
    }

    /** @param list<OrderLineItemEntity> $items */
    private function transaction(float $total, array $items): OrderTransactionEntity
    {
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
        $customer->setEmail('test@example.invalid');
        $currency = new CurrencyEntity();
        $currency->setIsoCode('EUR');
        $none  = new CalculatedTaxCollection();
        $rules = new TaxRuleCollection();
        $order = new OrderEntity();
        $order->setId('order');
        $order->setOrderNumber('TEST-1001');
        $order->setCurrency($currency);
        $order->setBillingAddress($address);
        $order->setOrderCustomer($customer);
        $order->setAmountTotal($total);
        $order->setShippingTotal(0);
        $order->setShippingCosts(new CalculatedPrice(0, 0, $none, $rules));
        $order->setPrice(new CartPrice($total, $total, $total, $none, $rules, CartPrice::TAX_STATE_GROSS));
        $order->setLineItems(new OrderLineItemCollection($items));
        $transaction = new OrderTransactionEntity();
        $transaction->setId('transaction');
        $transaction->setOrder($order);
        $transaction->setAmount(new CalculatedPrice($total, $total, $none, $rules));

        return $transaction;
    }
}
