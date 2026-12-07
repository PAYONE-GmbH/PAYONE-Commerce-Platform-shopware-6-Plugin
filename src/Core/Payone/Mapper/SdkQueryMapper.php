<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Mapper;

use PayoneCommercePlatform\Sdk\Models\ExtendedCheckoutStatus;
use PayoneCommercePlatform\Sdk\Models\PaymentChannel;
use PayoneCommercePlatform\Sdk\Models\StatusCheckout;
use PayoneCommercePlatform\Sdk\Queries\GetCheckoutsQuery;
use PayoneCommercePlatform\Sdk\Queries\GetCommerceCasesQuery;
use PayoneCommercePlatform\Shopware6\Core\Payone\Request\Checkout\GetCheckoutsRequest;
use PayoneCommercePlatform\Shopware6\Core\Payone\Request\CommerceCase\GetCommerceCasesRequest;

final readonly class SdkQueryMapper
{
    public function mapCommerceCases(GetCommerceCasesRequest $request): GetCommerceCasesQuery
    {
        $query = (new GetCommerceCasesQuery())
            ->setOffset($request->offset)
            ->setSize($request->size)
            ->setFromDate(null === $request->fromDate ? null : \DateTime::createFromImmutable($request->fromDate))
            ->setToDate(null === $request->toDate ? null : \DateTime::createFromImmutable($request->toDate))
            ->setCommerceCaseId($request->commerceCaseId)
            ->setMerchantReference($request->merchantReference)
            ->setMerchantCustomerId($request->merchantCustomerId);

        if (null !== $request->includeCheckoutStatus) {
            $query->setIncludeCheckoutStatus($this->mapCheckoutStatusList($request->includeCheckoutStatus));
        }
        if (null !== $request->includePaymentChannel) {
            $query->setIncludePaymentChannel($this->mapPaymentChannelList($request->includePaymentChannel));
        }

        return $query;
    }

    public function mapCheckouts(GetCheckoutsRequest $request): GetCheckoutsQuery
    {
        $query = (new GetCheckoutsQuery())
            ->setOffset($request->offset)
            ->setSize($request->size)
            ->setFromDate(null === $request->fromDate ? null : \DateTime::createFromImmutable($request->fromDate))
            ->setToDate(null === $request->toDate ? null : \DateTime::createFromImmutable($request->toDate))
            ->setFromCheckoutAmount($request->fromCheckoutAmount)
            ->setToCheckoutAmount($request->toCheckoutAmount)
            ->setFromOpenAmount($request->fromOpenAmount)
            ->setToOpenAmount($request->toOpenAmount)
            ->setFromCollectedAmount($request->fromCollectedAmount)
            ->setToCollectedAmount($request->toCollectedAmount)
            ->setFromCancelledAmount($request->fromCancelledAmount)
            ->setToCancelledAmount($request->toCancelledAmount)
            ->setFromRefundAmount($request->fromRefundAmount)
            ->setToRefundAmount($request->toRefundAmount)
            ->setFromChargebackAmount($request->fromChargebackAmount)
            ->setToChargebackAmount($request->toChargebackAmount)
            ->setCheckoutId($request->checkoutId)
            ->setMerchantReference($request->merchantReference)
            ->setMerchantCustomerId($request->merchantCustomerId)
            ->setIncludePaymentProductId($request->includePaymentProductId)
            ->setPaymentReference($request->paymentReference)
            ->setPaymentId($request->paymentId)
            ->setFirstName($request->firstName)
            ->setSurname($request->surname)
            ->setEmail($request->email)
            ->setPhoneNumber($request->phoneNumber)
            ->setDateOfBirth($request->dateOfBirth)
            ->setCompanyInformation($request->companyInformation)
            ->setTerminalId($request->terminalId)
            ->setReportingToken($request->reportingToken);

        if (null !== $request->includeCheckoutStatus) {
            $query->setIncludeCheckoutStatus($this->mapCheckoutStatusList($request->includeCheckoutStatus));
        }
        if (null !== $request->includeExtendedCheckoutStatus) {
            $query->setIncludeExtendedCheckoutStatus(
                $this->mapExtendedCheckoutStatusList($request->includeExtendedCheckoutStatus),
            );
        }
        if (null !== $request->includePaymentChannel) {
            $query->setIncludePaymentChannel($this->mapPaymentChannelList($request->includePaymentChannel));
        }

        return $query;
    }

    /**
     * @param list<string> $values
     * @return list<StatusCheckout>
     */
    private function mapCheckoutStatusList(array $values): array
    {
        $mapped = [];
        foreach ($values as $value) {
            $status = StatusCheckout::tryFrom($value);
            if (null !== $status) {
                $mapped[] = $status;
            }
        }

        return $mapped;
    }

    /**
     * @param list<string> $values
     * @return list<ExtendedCheckoutStatus>
     */
    private function mapExtendedCheckoutStatusList(array $values): array
    {
        $mapped = [];
        foreach ($values as $value) {
            $status = ExtendedCheckoutStatus::tryFrom($value);
            if (null !== $status) {
                $mapped[] = $status;
            }
        }

        return $mapped;
    }

    /**
     * @param list<string> $values
     * @return list<PaymentChannel>
     */
    private function mapPaymentChannelList(array $values): array
    {
        $mapped = [];
        foreach ($values as $value) {
            $channel = PaymentChannel::tryFrom($value);
            if (null !== $channel) {
                $mapped[] = $channel;
            }
        }

        return $mapped;
    }
}
