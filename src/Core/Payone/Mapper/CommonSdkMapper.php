<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Mapper;

use PayoneCommercePlatform\Sdk\Models\Address;
use PayoneCommercePlatform\Sdk\Models\AddressPersonal;
use PayoneCommercePlatform\Sdk\Models\AmountOfMoney;
use PayoneCommercePlatform\Sdk\Models\BusinessRelation as SdkBusinessRelation;
use PayoneCommercePlatform\Sdk\Models\CartItemInput;
use PayoneCommercePlatform\Sdk\Models\CartItemInvoiceData;
use PayoneCommercePlatform\Sdk\Models\CartItemPatch;
use PayoneCommercePlatform\Sdk\Models\CompanyInformation;
use PayoneCommercePlatform\Sdk\Models\ContactDetails;
use PayoneCommercePlatform\Sdk\Models\Customer;
use PayoneCommercePlatform\Sdk\Models\CustomerDevice;
use PayoneCommercePlatform\Sdk\Models\OrderLineDetailsInput;
use PayoneCommercePlatform\Sdk\Models\OrderLineDetailsPatch;
use PayoneCommercePlatform\Sdk\Models\PersonalInformation;
use PayoneCommercePlatform\Sdk\Models\PersonalName;
use PayoneCommercePlatform\Sdk\Models\ProductType;
use PayoneCommercePlatform\Sdk\Models\References;
use PayoneCommercePlatform\Sdk\Models\Shipping;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\AddressDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\CustomerDeviceDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\CustomerDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\LineItemDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\LineItemPatchDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\MoneyDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\TransactionReferenceDto;

final readonly class CommonSdkMapper
{
    public function mapMoney(MoneyDto|null $money): AmountOfMoney|null
    {
        return null === $money ? null : new AmountOfMoney($money->amount, $money->currencyCode);
    }

    public function mapReference(TransactionReferenceDto $reference): References
    {
        return new References($reference->merchantReference, $reference->descriptor, $reference->merchantParameters);
    }

    public function mapCustomer(CustomerDto|null $customer): Customer|null
    {
        if (null === $customer) {
            return null;
        }

        $name                = $this->mapPersonalName($customer->firstName, $customer->surname, $customer->title);
        $personalInformation = null;
        if (null !== $name || null !== $customer->dateOfBirth) {
            $personalInformation = new PersonalInformation(
                dateOfBirth: $customer->dateOfBirth,
                name: $name,
            );
        }

        return new Customer(
            companyInformation: null === $customer->companyName ? null : new CompanyInformation($customer->companyName),
            merchantCustomerId: $customer->merchantCustomerId,
            billingAddress: $this->mapAddress($customer->billingAddress),
            contactDetails: null === $customer->email && null === $customer->phoneNumber
                ? null
                : new ContactDetails($customer->email, $customer->phoneNumber),
            fiscalNumber: $customer->fiscalNumber,
            locale: $customer->locale,
            personalInformation: $personalInformation,
            businessRelation: null === $customer->businessRelation
                ? null
                : SdkBusinessRelation::from($customer->businessRelation->value),
        );
    }

    public function mapAddress(AddressDto|null $address): Address|null
    {
        if (null === $address) {
            return null;
        }

        return new Address(
            additionalInfo: $address->additionalInfo,
            city: $address->city,
            countryCode: $address->countryCode,
            houseNumber: $address->houseNumber,
            state: $address->state,
            street: $address->street,
            zip: $address->zip,
        );
    }

    public function mapShipping(AddressDto|null $address): Shipping|null
    {
        if (null === $address) {
            return null;
        }

        return new Shipping(new AddressPersonal(
            additionalInfo: $address->additionalInfo,
            city: $address->city,
            countryCode: $address->countryCode,
            houseNumber: $address->houseNumber,
            state: $address->state,
            street: $address->street,
            zip: $address->zip,
            name: $this->mapPersonalName($address->firstName, $address->surname, $address->title),
        ));
    }

    public function mapCustomerDevice(CustomerDeviceDto|null $device): CustomerDevice|null
    {
        return null === $device ? null : new CustomerDevice(
            $device->ipAddress,
            $device->deviceToken,
            $device->acceptHeader,
            $device->userAgent,
        );
    }

    public function mapLineItem(LineItemDto $item): CartItemInput
    {
        return new CartItemInput(
            invoiceData: new CartItemInvoiceData($item->label),
            orderLineDetails: new OrderLineDetailsInput(
                productPrice: $item->unitPrice,
                quantity: $item->quantity,
                productCode: $item->productNumber,
                productType: ProductType::from($item->type->value),
                taxAmount: $item->taxAmount,
                taxAmountPerUnit: $item->taxAmountPerUnit,
                productUrl: $item->productUrl,
                productImageUrl: $item->productImageUrl,
                productCategoryPath: $item->productCategoryPath,
                merchantShopDeliveryReference: $item->merchantShopDeliveryReference,
                productName: $item->label,
            ),
        );
    }

    public function mapLineItemPatch(LineItemPatchDto $item): CartItemPatch
    {
        return new CartItemPatch(
            invoiceData: null === $item->label ? null : new CartItemInvoiceData($item->label),
            orderLineDetails: new OrderLineDetailsPatch(
                productPrice: $item->unitPrice,
                quantity: $item->quantity,
                productCode: $item->productNumber,
                productType: ProductType::from($item->type->value),
                taxAmount: $item->taxAmount,
                taxAmountPerUnit: $item->taxAmountPerUnit,
                productUrl: $item->productUrl,
                productImageUrl: $item->productImageUrl,
                productCategoryPath: $item->productCategoryPath,
                merchantShopDeliveryReference: $item->merchantShopDeliveryReference,
                id: $item->payoneItemId,
            ),
        );
    }

    private function mapPersonalName(
        string|null $firstName,
        string|null $surname,
        string|null $title,
    ): PersonalName|null {
        if (null === $firstName && null === $surname && null === $title) {
            return null;
        }

        return new PersonalName($firstName, $surname, $title);
    }
}
