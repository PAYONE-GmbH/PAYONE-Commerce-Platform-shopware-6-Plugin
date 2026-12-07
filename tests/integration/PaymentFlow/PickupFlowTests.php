<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Tests\Integration\PaymentFlow;

use PayoneCommercePlatform\Shopware6\Integration\Aftersales\DeliveryAftersalesResolver;
use PayoneCommercePlatform\Shopware6\Integration\Payment\CheckoutSnapshot;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;

trait PickupFlowTests
{
    public function testPaymentAloneDoesNotMarkClickCollectAsCollected(): void
    {
        $this->mapped();
        $this->delivery();
        $this->assertPickupActions(CheckoutSnapshot::fromDto($this->checkout('CAPTURED', 1198)), []);
    }
    public function testClickCollectDeliveryUsesARemoteSyncContextWithoutAnAftersalesLoop(): void
    {
        $this->mapped();
        $this->delivery();
        $this->assertPickupActions(
            CheckoutSnapshot::fromDto(
                $this->checkout(
                    'CAPTURED',
                    1198,
                    itemStatus: 'DELIVERED',
                ),
            ),
            [ 'ship' ],
        );
        self::assertSame(
            0,
            (int) $this->db->fetchOne('SELECT COUNT(*) FROM payone_commerce_platform_aftersales_queue'),
        );
    }
    public function testClickCollectPartialReturnUsesLegalDeliveryTransitions(): void
    {
        $this->mapped();
        $this->delivery();
        $snapshot = CheckoutSnapshot::fromDto(
            $this->checkout(
                'CAPTURED',
                699,
                499,
                itemStatuses: [
                    [ 'status' => 'DELIVERED', 'quantity' => 1 ],
                    [ 'status' => 'RETURNED', 'quantity' => 1 ],
                ],
            ),
        );
        $this->assertPickupActions($snapshot, [ 'ship', 'return_partially' ]);
        self::assertSame(
            0,
            (int) $this->db->fetchOne('SELECT COUNT(*) FROM payone_commerce_platform_aftersales_queue'),
        );
    }
    public function testOrdinaryShippingIsNotUpdatedByClickCollectStatus(): void
    {
        $this->mapped();
        $this->delivery();
        $this->configValues['pickupShippingMethodIds'] = [ Uuid::randomHex() ];
        $this->assertPickupActions(
            CheckoutSnapshot::fromDto(
                $this->checkout(
                    'CAPTURED',
                    1198,
                    itemStatus: 'DELIVERED',
                ),
            ),
            [],
        );
    }
    public function testLocalDeliveryStatusQueuesAftersalesOnce(): void
    {
        $this->mapped();
        $deliveryId = $this->delivery();
        $this->db->update(
            'order_delivery',
            [ 'state_id' => $this->stateIds['shipped'] ],
            [ 'id' => Uuid::fromHexToBytes($deliveryId) ],
        );
        $subscriber = new \PayoneCommercePlatform\Shopware6\Subscriber\AftersalesSubscriber(
            $this->store,
            $this->queue,
            new DeliveryAftersalesResolver($this->deliveryRepository),
            $this->settings,
        );
        $event = $this->deliveryEvent(
            $deliveryId,
            'shipped',
            Context::createDefaultContext(),
        );
        $subscriber->transition($event);
        $subscriber->transition($event);
        $row = $this->db->fetchAssociative('SELECT * FROM payone_commerce_platform_aftersales_queue');
        self::assertSame('capture', $row['operation']);
        self::assertSame(
            [],
            \PayoneCommercePlatform\Shopware6\Tests\Unit\JsonSerializerFactory::create()->decodeArray($row['selection']),
        );
        self::assertSame(
            1,
            (int) $this->db->fetchOne('SELECT COUNT(*) FROM payone_commerce_platform_aftersales_queue'),
        );
    }
}
