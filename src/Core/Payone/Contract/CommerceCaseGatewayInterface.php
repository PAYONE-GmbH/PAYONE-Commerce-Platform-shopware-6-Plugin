<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Contract;

use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\CommerceCase\CommerceCaseCollectionDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\CommerceCase\CommerceCaseResultDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Request\CommerceCase\CreateCommerceCaseRequest;
use PayoneCommercePlatform\Shopware6\Core\Payone\Request\CommerceCase\GetCommerceCaseRequest;
use PayoneCommercePlatform\Shopware6\Core\Payone\Request\CommerceCase\GetCommerceCasesRequest;
use PayoneCommercePlatform\Shopware6\Core\Payone\Request\CommerceCase\UpdateCommerceCaseRequest;

interface CommerceCaseGatewayInterface
{
    public function create(CreateCommerceCaseRequest $request): CommerceCaseResultDto;

    public function get(GetCommerceCaseRequest $request): CommerceCaseResultDto;

    public function search(GetCommerceCasesRequest $request): CommerceCaseCollectionDto;

    public function updateCustomer(UpdateCommerceCaseRequest $request): void;
}
