<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Integration\Payment;

use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\CustomerDeviceDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Enum\AuthorizationMode;
use PayoneCommercePlatform\Shopware6\Core\Payone\Enum\Environment;
use PayoneCommercePlatform\Shopware6\Struct\PaymentProfileConfigStruct;
use PayoneCommercePlatform\Shopware6\Struct\PcpExtraConfigInterface;
use Symfony\Component\HttpFoundation\Request;

final readonly class PaymentMethodContext
{
    /**
     * @param array<string, string> $input
     */
    public function __construct(
        public PaymentProfileConfigStruct $profile,
        public array $input,
        public Request $request,
        public string $returnUrl,
        public string $reference,
        /** PAYONE environment of this payment attempt, null where it is not known (live is assumed then). */
        public Environment|null $environment = null,
    ) {
    }

    public function technicalName(): string
    {
        return $this->profile->getTechnicalName();
    }

    /**
     * @template T of PcpExtraConfigInterface
     * @param class-string<T> $class
     * @return T
     */
    public function extraConfig(string $class): PcpExtraConfigInterface
    {
        return $this->profile->requireExtraConfig($class);
    }

    public function authorizationMode(): AuthorizationMode
    {
        return in_array(
            $this->profile->getAuthorizationMethod(),
            [ 'sale', 'authorization' ],
            true,
        ) ? AuthorizationMode::Sale : AuthorizationMode::PreAuthorization;
    }

    public function customerDevice(): CustomerDeviceDto
    {
        return new CustomerDeviceDto(
            $this->request->getClientIp(),
            $this->input['deviceToken'] ?? null,
            $this->request->headers->get('accept'),
            mb_substr(
                $this->request->headers->get('user-agent') ?? '',
                0,
                255,
            ),
        );
    }
}
