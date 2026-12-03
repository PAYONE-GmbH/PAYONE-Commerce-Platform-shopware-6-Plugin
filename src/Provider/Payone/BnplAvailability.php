<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Provider\Payone;

use Shopware\Core\Checkout\Customer\Aggregate\CustomerAddress\CustomerAddressEntity;
use Shopware\Core\Checkout\Order\Aggregate\OrderAddress\OrderAddressEntity;
use Shopware\Core\Checkout\Order\OrderEntity;

/**
 * Where PAYONE offers its secured (BNPL) payment methods: only in Germany and Austria, only in euro, only when
 * goods go to the billing address, and secured direct debit only for consumers.
 */
final readonly class BnplAvailability
{
    public const COUNTRIES = [ 'DE', 'AT' ];

    /**
     * Before login there is no address yet; placing the order always has one.
     */
    public function allows(
        CustomerAddressEntity|OrderAddressEntity|null $billing,
        CustomerAddressEntity|OrderAddressEntity|null $shipping,
        string $currency,
        bool $businessCustomersAllowed,
    ): bool {
        if ('EUR' !== strtoupper($currency)) {
            return false;
        }

        if (null === $billing) {
            return true;
        }
        $country = $billing->getCountry()?->getIso();

        if (null !== $country && !in_array(strtoupper($country), self::COUNTRIES, true)) {
            return false;
        }

        if (!$businessCustomersAllowed && '' !== trim($billing->getCompany() ?? '')) {
            return false;
        }

        return null === $shipping || self::sameAddress($billing, $shipping);
    }

    /**
     * The same rules for an existing order, with the addresses of the order instead of the customer's current ones.
     */
    public function allowsOrder(OrderEntity $order, bool $businessCustomersAllowed): bool
    {
        $billing = $order->getBillingAddress();

        return null !== $billing && $this->allows(
            $billing,
            $order->getDeliveries()?->first()?->getShippingOrderAddress(),
            $order->getCurrency()?->getIsoCode() ?? '',
            $businessCustomersAllowed,
        );
    }

    /**
     * Two address records are the same address when everything that ends up on the parcel matches.
     */
    private static function sameAddress(
        CustomerAddressEntity|OrderAddressEntity $billing,
        CustomerAddressEntity|OrderAddressEntity $shipping,
    ): bool {
        if ($billing->getId() === $shipping->getId()) {
            return true;
        }
        $fields = static fn (CustomerAddressEntity|OrderAddressEntity $address): array => array_map(
            static fn (string|null $value): string => mb_strtolower(trim($value ?? '')),
            [
                $address->getCompany(),
                $address->getFirstName(),
                $address->getLastName(),
                $address->getStreet(),
                $address->getAdditionalAddressLine1(),
                $address->getAdditionalAddressLine2(),
                $address->getZipcode(),
                $address->getCity(),
                $address->getCountryId(),
            ],
        );

        return $fields($billing) === $fields($shipping);
    }
}
