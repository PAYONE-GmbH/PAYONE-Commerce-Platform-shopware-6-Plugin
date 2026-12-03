<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Installer;

use NetInventors\Shopware6PluginInstaller\UpdaterInterface;
use Shopware\Core\Framework\Plugin\Context\UpdateContext;
use Symfony\Component\DependencyInjection\ContainerInterface;

final readonly class PaymentMethodUpdater implements UpdaterInterface
{
    public function __construct(
        private ContainerInterface $container,
        private string $directory,
        private string $fallbackIsoCode,
    ) {
    }

    #[\Override]
    public function update(UpdateContext $updateContext): void
    {
        $installer = new PaymentMethodInstaller($this->container, $this->directory, $this->fallbackIsoCode);

        $installer->upsertPaymentMethods($updateContext);
    }

    #[\Override]
    public function postUpdate(UpdateContext $updateContext): void
    {
    }
}
