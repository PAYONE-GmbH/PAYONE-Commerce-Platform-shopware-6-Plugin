<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Tests\Unit;

use PayoneCommercePlatform\Shopware6\Provider\ApplePay\Struct\AppleWalletHeader;
use PayoneCommercePlatform\Shopware6\Provider\ApplePay\Struct\AppleWalletToken;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Serializer\Exception\NotEncodableValueException;
use Symfony\Component\Serializer\Exception\NotNormalizableValueException;

final class JsonSerializerTest extends TestCase
{
    public function testStoredSnapshotKeepsAssociativeKeysAndIntegerAmounts(): void
    {
        $snapshot = [
            'amounts'        => [ 'collected' => 100, 'open' => 0 ],
            'requestedItems' => [ [ 'id' => 'local-item', 'quantity' => 1 ] ],
            'selection'      => [ 'local-item' => 1 ],
        ];
        $json = JsonSerializerFactory::create();
        self::assertSame($snapshot, $json->decodeArray($json->encode($snapshot)));
    }

    public function testOperationHashInputKeepsTheExistingJsonRepresentation(): void
    {
        $json = JsonSerializerFactory::create();
        self::assertSame(
            '["transaction","capture",{"item":1},false,"",100]',
            $json->encode(
                [
                    'transaction',
                    'capture',
                    [ 'item' => 1 ],
                    false,
                    '',
                    100,
                ],
            ),
        );
        self::assertSame(
            '[1,1.25,"A\/B","\u00e4"]',
            $json->encode(
                [
                    1.0,
                    1.25,
                    'A/B',
                    'ä',
                ],
            ),
        );
    }

    public function testAppleWalletHeaderIsDeserializedIntoItsDeclaredType(): void
    {
        $json  = JsonSerializerFactory::create();
        $token = $json->deserialize(
            '{"data":"ZGF0YQ==","signature":"c2lnbmF0dXJl","header":{"ephemeralPublicKey":"a2V5","publicKeyHash":"aGFzaA==","transactionId":"reference"},"version":"EC_v1"}',
            AppleWalletToken::class,
        );
        self::assertInstanceOf(AppleWalletHeader::class, $token->header);
        self::assertSame('ZGF0YQ==', $token->data);
        self::assertSame('reference', $token->header->transactionId);
        self::assertNull($token->header->applicationData);
    }

    #[DataProvider('scalarDocuments')]
    public function testScalarJsonCannotBeUsedAsAnArrayDocument(string $document): void
    {
        $this->expectException(NotNormalizableValueException::class);
        JsonSerializerFactory::create()->decodeArray($document);
    }

    /** @return list<array{string}> */
    public static function scalarDocuments(): array
    {
        return [
            [ 'null' ],
            [ 'false' ],
            [ '1' ],
            [ '1.5' ],
            [ '"text"' ],
        ];
    }

    public function testMalformedJsonIsRejected(): void
    {
        $this->expectException(NotEncodableValueException::class);
        JsonSerializerFactory::create()->decodeArray('{');
    }

    public function testJsonRecursionLimitIsStillEnforced(): void
    {
        $this->expectException(NotEncodableValueException::class);
        JsonSerializerFactory::create()->decodeArray('{"one":{"two":{"three":[]}}}', 3);
    }
}
