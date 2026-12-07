<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Tests\Unit;

use PayoneCommercePlatform\Sdk\Models\CartItemInvoiceData;
use PayoneCommercePlatform\Sdk\Models\CartItemResult;
use PayoneCommercePlatform\Sdk\Models\CheckoutResponse;
use PayoneCommercePlatform\Sdk\Models\OrderLineDetailsResult;
use PayoneCommercePlatform\Sdk\Models\ShoppingCartResult;
use PayoneCommercePlatform\Shopware6\Core\Payone\Mapper\SdkResponseMapper;
use PayoneCommercePlatform\Shopware6\Integration\Payment\CheckoutBinding;
use PayoneCommercePlatform\Shopware6\Integration\Payment\CheckoutSnapshot;
use PHPUnit\Framework\TestCase;

final class CheckoutBindingTest extends TestCase
{
    public function testNativeSdkGetResponseRestoresPersistedShopwareItemId(): void
    {
        $checkout = $this->remote();
        self::assertNull($checkout->lineItems[0]->localId);
        $bound = CheckoutBinding::bind(
            $checkout,
            [
                'items' => [
                    [
                        'id'        => 'shopware-item',
                        'remoteId'  => 'remote-1',
                        'unitPrice' => 499,
                        'quantity'  => 2,
                    ],
                ],
            ],
        );
        self::assertSame('shopware-item', $bound->lineItems[0]->localId);
        self::assertSame('remote-1', $bound->lineItems[0]->payoneItemId);
        self::assertSame('shopware-item', CheckoutSnapshot::fromDto($bound)['items'][0]['id']);
    }

    public function testTimeoutRecoveryCanMatchFrozenCartWithoutACreateResponse(): void
    {
        $bound = CheckoutBinding::bind(
            $this->remote(),
            [
                'requestedItems' => [
                    [
                        'id'            => 'shopware-item',
                        'productNumber' => 'SKU-1',
                        'label'         => 'Product',
                        'unitPrice'     => 499,
                        'quantity'      => 2,
                    ],
                ],
            ],
        );
        self::assertSame('shopware-item', $bound->lineItems[0]->localId);
    }

    public function testPriceChangeCannotSilentlyRemapAnItem(): void
    {
        $this->expectException(\RuntimeException::class);
        CheckoutBinding::bind(
            $this->remote(),
            [
                'items' => [
                    [
                        'id'        => 'shopware-item',
                        'remoteId'  => 'remote-1',
                        'unitPrice' => 1,
                        'quantity'  => 2,
                    ],
                ],
            ],
        );
    }

    public function testUnknownRemoteItemCannotBecomeACaptureSelection(): void
    {
        $this->expectException(\RuntimeException::class);
        CheckoutBinding::bind($this->remote(), []);
    }

    public function testMissingCartItemCannotSilentlyDisappearFromAftersales(): void
    {
        $this->expectException(\RuntimeException::class);
        CheckoutBinding::bind(
            $this->remote(),
            [
                'requestedItems' => [
                    [
                        'id'            => 'shopware-item',
                        'productNumber' => 'SKU-1',
                        'label'         => 'Product',
                        'unitPrice'     => 499,
                        'quantity'      => 2,
                    ],
                    [
                        'id'            => 'shipping',
                        'productNumber' => null,
                        'label'         => 'Shipping',
                        'unitPrice'     => 200,
                        'quantity'      => 1,
                    ],
                ],
            ],
        );
    }

    public function testFrozenDiscountTypeSurvivesAGetResponseWithoutTheOptionalProductType(): void
    {
        $bound = CheckoutBinding::bind(
            $this->remote(),
            [
                'requestedItems' => [
                    [
                        'id'            => 'shopware-item',
                        'productNumber' => 'SKU-1',
                        'label'         => 'Product',
                        'unitPrice'     => 499,
                        'quantity'      => 2,
                        'type'          => 'DISCOUNT',
                    ],
                ],
            ],
        );
        self::assertSame(
            \PayoneCommercePlatform\Shopware6\Core\Payone\Enum\ProductType::Discount,
            $bound->lineItems[0]->type,
        );
        self::assertSame('DISCOUNT', CheckoutSnapshot::fromDto($bound)['items'][0]['type']);
    }

    private function remote(): \PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Checkout\CheckoutResultDto
    {
        $response = new CheckoutResponse(
            checkoutId: 'checkout',
            shoppingCart: new ShoppingCartResult(
                [
                    new CartItemResult(
                        new CartItemInvoiceData('Product'),
                        new OrderLineDetailsResult(
                            499,
                            2,
                            'SKU-1',
                            id: 'remote-1',
                        ),
                    ),
                ],
            ),
        );

        return (new SdkResponseMapper())->mapCheckout($response);
    }
}
