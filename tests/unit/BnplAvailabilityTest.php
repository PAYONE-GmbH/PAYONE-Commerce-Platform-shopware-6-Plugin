<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Tests\Unit;

use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\CustomerDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Enum\BusinessRelation;
use PayoneCommercePlatform\Shopware6\Core\Payone\Mapper\CommonSdkMapper;
use PayoneCommercePlatform\Shopware6\Provider\Payone\BnplAvailability;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Checkout\Customer\Aggregate\CustomerAddress\CustomerAddressEntity;
use Shopware\Core\Checkout\Order\Aggregate\OrderAddress\OrderAddressEntity;
use Shopware\Core\Checkout\Order\Aggregate\OrderDelivery\OrderDeliveryCollection;
use Shopware\Core\Checkout\Order\Aggregate\OrderDelivery\OrderDeliveryEntity;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\System\Country\CountryEntity;
use Shopware\Core\System\Currency\CurrencyEntity;

class BnplAvailabilityTest extends TestCase
{
    public function testBnplIsOnlyOfferedInGermanyAndAustriaInEuro(): void
    {
        $availability = new BnplAvailability();

        self::assertTrue($availability->allows(self::address('DE'), null, 'EUR', true));
        self::assertTrue($availability->allows(self::address('at'), null, 'EUR', true));
        self::assertFalse($availability->allows(self::address('ES'), null, 'EUR', true));
        self::assertFalse($availability->allows(self::address('DE'), null, 'CHF', true));
    }

    public function testDeliveryToAnotherAddressIsNotAllowed(): void
    {
        $availability = new BnplAvailability();
        $billing      = self::address('DE');

        self::assertTrue($availability->allows($billing, $billing, 'EUR', true));
        // A second address record with the same content is still the billing address.
        self::assertTrue($availability->allows($billing, self::address('DE', street: ' musterstraße 1 '), 'EUR', true));
        self::assertFalse($availability->allows($billing, self::address('DE', street: 'Andere Straße 2'), 'EUR', true));
    }

    public function testOnlyTheSecuredInvoiceAcceptsBusinessCustomers(): void
    {
        $availability = new BnplAvailability();
        $company      = self::address('DE', company: 'Muster GmbH');

        self::assertTrue($availability->allows($company, null, 'EUR', true));
        self::assertFalse($availability->allows($company, null, 'EUR', false));
        self::assertTrue($availability->allows(self::address('DE', company: ' '), null, 'EUR', false));
    }

    public function testBnplStaysListedWhileTheAddressIsStillUnknown(): void
    {
        self::assertTrue((new BnplAvailability())->allows(null, null, 'EUR', false));
    }

    public function testAnExistingOrderIsCheckedWithItsOwnAddresses(): void
    {
        // On the order edit page the checkout gateway sees the customer's current addresses, not the order's.
        $availability = new BnplAvailability();
        $order        = static function (string $billingCountry, string $shippingStreet): OrderEntity {
            $address = static function (string $country, string $street): OrderAddressEntity {
                $address = new OrderAddressEntity();
                $address->setId(md5($country . $street));
                $address->setFirstName('Max');
                $address->setLastName('Mustermann');
                $address->setStreet($street);
                $address->setZipcode('10115');
                $address->setCity('Berlin');
                $address->setCountryId('country-' . strtolower($country));
                $countryEntity = new CountryEntity();
                $countryEntity->setIso($country);
                $address->setCountry($countryEntity);

                return $address;
            };
            $delivery = new OrderDeliveryEntity();
            $delivery->setId('delivery');
            $delivery->setShippingOrderAddress($address($billingCountry, $shippingStreet));
            $currency = new CurrencyEntity();
            $currency->setIsoCode('EUR');
            $order = new OrderEntity();
            $order->setBillingAddress($address($billingCountry, 'Musterstraße 1'));
            $order->setDeliveries(new OrderDeliveryCollection([ $delivery ]));
            $order->setCurrency($currency);

            return $order;
        };

        self::assertTrue($availability->allowsOrder($order('DE', 'Musterstraße 1'), false));
        self::assertFalse($availability->allowsOrder($order('DE', 'Andere Straße 2'), false));
        self::assertFalse($availability->allowsOrder($order('ES', 'Musterstraße 1'), false));
    }

    public function testBusinessRelationIsSentToPayone(): void
    {
        $customer = (new CommonSdkMapper())->mapCustomer(
            new CustomerDto(companyName: 'Muster GmbH', businessRelation: BusinessRelation::B2B),
        );

        self::assertSame('B2B', $customer?->getBusinessRelation()?->value);
    }

    private static function address(string $country, string $street = 'Musterstraße 1', string $company = ''): CustomerAddressEntity
    {
        $address = new CustomerAddressEntity();
        $address->setId(md5($country . $street . $company));
        $address->setCompany($company);
        $address->setFirstName('Max');
        $address->setLastName('Mustermann');
        $address->setStreet($street);
        $address->setZipcode('10115');
        $address->setCity('Berlin');
        $address->setCountryId('country-' . strtolower($country));
        $countryEntity = new CountryEntity();
        $countryEntity->setIso($country);
        $address->setCountry($countryEntity);

        return $address;
    }
}
