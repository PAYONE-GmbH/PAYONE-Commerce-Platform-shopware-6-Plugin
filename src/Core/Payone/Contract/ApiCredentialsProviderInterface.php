<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Contract;

use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\ApiCredentialsDto;

interface ApiCredentialsProviderInterface
{
    public function get(string|null $salesChannelId = null): ApiCredentialsDto;
}
