<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Contract;

use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Authentication\AuthenticationTokenResultDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Request\Authentication\GetAuthenticationTokensRequest;

interface AuthenticationGatewayInterface
{
    public function createToken(GetAuthenticationTokensRequest $request): AuthenticationTokenResultDto;
}
