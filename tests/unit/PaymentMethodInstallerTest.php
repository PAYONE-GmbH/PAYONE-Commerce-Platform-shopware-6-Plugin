<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Tests\Unit;

use PayoneCommercePlatform\Shopware6\Installer\PaymentMethodInstaller;
use PayoneCommercePlatform\Shopware6\Provider\Card\PaymentMethod\CardPaymentMethod;
use PayoneCommercePlatform\Shopware6\Provider\Payone\PaymentMethod\PayoneSecuredInvoicePaymentMethod;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Event\EntityWrittenContainerEvent;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\IdSearchResult;
use Shopware\Core\Framework\Migration\MigrationCollection;
use Shopware\Core\Framework\Plugin;
use Shopware\Core\Framework\Plugin\Context\InstallContext;
use Symfony\Component\DependencyInjection\ContainerInterface;

final class PaymentMethodInstallerTest extends TestCase
{
    /**
     * After a failed payment, Shopware's order edit page only offers methods with "after order" enabled.
     * Methods that work on an existing order must be offered there; the risk-checked BNPL methods
     * must not be retried on an existing order.
     */
    public function testAfterOrderPaymentIsEnabledForMethodsUsableOnExistingOrders(): void
    {
        $afterOrder = array_column($this->upsertedPayloads([]), 'afterOrderEnabled', 'technicalName');
        ksort($afterOrder);

        self::assertSame(
            [
                'pcp_apple_pay'            => true,
                'pcp_card'                 => true,
                'pcp_debit'                => true,
                'pcp_google_pay'           => true,
                'pcp_paypal_v2'            => true,
                'pcp_secured_direct_debit' => false,
                'pcp_secured_invoice'      => false,
                'pcp_wero'                 => true,
            ],
            $afterOrder,
        );
    }

    /**
     * The flag is a merchant setting in the administration. Updates and reinstalls must not overwrite it.
     */
    public function testExistingPaymentMethodsKeepTheirAfterOrderSetting(): void
    {
        $payloads = array_column(
            $this->upsertedPayloads([ CardPaymentMethod::UUID, PayoneSecuredInvoicePaymentMethod::UUID ]),
            null,
            'technicalName',
        );

        self::assertArrayNotHasKey('afterOrderEnabled', $payloads['pcp_card']);
        self::assertArrayNotHasKey('afterOrderEnabled', $payloads['pcp_secured_invoice']);
        self::assertTrue($payloads['pcp_paypal_v2']['afterOrderEnabled']);
    }

    /**
     * @param list<string> $existingIds
     * @return list<array<string, mixed>>
     */
    private function upsertedPayloads(array $existingIds): array
    {
        $payloads   = [];
        $repository = $this->createMock(EntityRepository::class);
        $repository->method('searchIds')->willReturnCallback(
            static fn (Criteria $criteria, Context $context): IdSearchResult => new IdSearchResult(
                count($existingIds),
                array_map(static fn (string $id): array => [ 'primaryKey' => $id, 'data' => [] ], $existingIds),
                $criteria,
                $context,
            ),
        );
        $repository->method('upsert')->willReturnCallback(
            function (array $data) use (&$payloads): EntityWrittenContainerEvent {
                $payloads = $data;

                return $this->createStub(EntityWrittenContainerEvent::class);
            },
        );
        $container = $this->createStub(ContainerInterface::class);
        $container->method('get')->willReturn($repository);

        (new PaymentMethodInstaller($container, dirname(__DIR__, 2) . '/src', 'en-GB'))->upsertPaymentMethods(
            new InstallContext(
                $this->createStub(Plugin::class),
                Context::createDefaultContext(),
                '6.7.0.0',
                '7.0.0',
                $this->createStub(MigrationCollection::class),
            ),
        );

        return $payloads;
    }
}
