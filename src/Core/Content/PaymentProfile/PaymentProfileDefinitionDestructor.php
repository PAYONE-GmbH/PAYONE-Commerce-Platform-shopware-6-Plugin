<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Content\PaymentProfile;

use NetInventors\Shopware6PluginInstaller\Database\AbstractEntityDefinitionDestructor;
use Shopware\Core\Framework\DataAbstractionLayer\EntityDefinition;

final class PaymentProfileDefinitionDestructor extends AbstractEntityDefinitionDestructor
{
    #[\Override]
    public function getEntityDefinition(): EntityDefinition
    {
        return new PaymentProfileDefinition();
    }
}
