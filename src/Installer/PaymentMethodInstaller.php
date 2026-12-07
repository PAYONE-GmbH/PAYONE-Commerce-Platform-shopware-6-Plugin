<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Installer;

use NetInventors\Shopware6PluginInstaller\InstallerInterface;
use PayoneCommercePlatform\Shopware6\PaymentMethod\PcpPaymentMethodRegistry;
use PayoneCommercePlatform\Shopware6\PaymentMethod\PcpPaymentMethodRegistryFactory;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\Plugin\Context\ActivateContext;
use Shopware\Core\Framework\Plugin\Context\InstallContext;
use Symfony\Component\DependencyInjection\ContainerInterface;

final readonly class PaymentMethodInstaller implements InstallerInterface
{
    private EntityRepository $paymentMethodRepository;

    private EntityRepository $salesChannelRepository;

    private EntityRepository $salesChannelPaymentMethodRepository;

    private PcpPaymentMethodRegistry $paymentMethodRegistry;

    public function __construct(
        private ContainerInterface $container,
        private string $directory,
        private string $fallbackIsoCode,
    ) {
        /** @var EntityRepository $paymentMethodRepository */
        $paymentMethodRepository = $this->container->get('payment_method.repository');

        /** @var EntityRepository $salesChannelRepository */
        $salesChannelRepository = $this->container->get('sales_channel.repository');

        /** @var EntityRepository $salesChannelPaymentMethodRepository */
        $salesChannelPaymentMethodRepository = $this->container->get('sales_channel_payment_method.repository');

        $this->paymentMethodRepository             = $paymentMethodRepository;
        $this->salesChannelRepository              = $salesChannelRepository;
        $this->salesChannelPaymentMethodRepository = $salesChannelPaymentMethodRepository;
        $this->paymentMethodRegistry               = PcpPaymentMethodRegistryFactory::create($this->directory);
    }

    #[\Override]
    public function install(InstallContext $installContext): void
    {
        $this->upsertPaymentMethods($installContext);
        $this->enableForAllSalesChannels($installContext->getContext());
    }

    #[\Override]
    public function postInstall(InstallContext $installContext): void
    {
    }

    #[\Override]
    public function activate(ActivateContext $activateContext): void
    {
    }

    public function upsertPaymentMethods(InstallContext $context): void
    {
        $payloads = [];
        $ids      = [];

        foreach ($this->paymentMethodRegistry as $paymentMethod) {
            $ids[] = $paymentMethod::getId();
        }
        $existing = [] === $ids ? [] : $this->paymentMethodRepository->searchIds(new Criteria($ids), $context->getContext())->getIds();

        foreach ($this->paymentMethodRegistry as $paymentMethod) {
            $translations = $paymentMethod->getTranslations();
            $payload      = [
                'id'                => $paymentMethod::getId(),
                'technicalName'     => $paymentMethod::getTechnicalName(),
                'handlerIdentifier' => $paymentMethod->getPaymentHandlerClassName(),
                'name'              => $translations[$this->fallbackIsoCode]['name'],
                'description'       => $translations[$this->fallbackIsoCode]['description'],
                'position'          => $paymentMethod->getPosition(),
                'translations'      => $translations,
            ];

            // Only a default for new payment methods; afterwards it is the merchant's setting in the administration.
            if (!in_array($paymentMethod::getId(), $existing, true)) {
                $payload['afterOrderEnabled'] = $paymentMethod->isAfterOrderEnabled();
            }
            $payloads[] = $payload;
        }

        if ([] !== $payloads) {
            $this->paymentMethodRepository->upsert($payloads, $context->getContext());
        }
    }

    private function enableForAllSalesChannels(Context $context): void
    {
        $salesChannelIds = $this->salesChannelRepository->searchIds(new Criteria(), $context)->getIds();

        $payloads = [];

        foreach ($this->paymentMethodRegistry as $paymentMethod) {
            foreach ($salesChannelIds as $salesChannelId) {
                $payloads[] = [
                    'salesChannelId'  => $salesChannelId,
                    'paymentMethodId' => $paymentMethod::getId(),
                ];
            }
        }

        if ([] !== $payloads) {
            $this->salesChannelPaymentMethodRepository->upsert($payloads, $context);
        }
    }
}
