<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Tests\Unit;

use PayoneCommercePlatform\Shopware6\UpdateCheck\PackagistMetadata;
use PayoneCommercePlatform\Shopware6\UpdateCheck\Release;
use PHPUnit\Framework\TestCase;

class PackagistMetadataTest extends TestCase
{
    private const PACKAGE = 'payone-gmbh/pcp-shopware-6';

    public function testExpandsTheMinifiedFormatAndSortsNewestFirst(): void
    {
        $releases = PackagistMetadata::releases(self::metadata([
            self::version('7.1.0', 'a', '>=6.7.0.0 <6.8.0.0'),
            [ 'version' => '7.0.1', 'source' => self::source('b') ],
            [ 'version' => '7.0.0', 'source' => self::source('c') ],
        ]), self::PACKAGE);

        self::assertSame([ '7.1.0', '7.0.1', '7.0.0' ], array_map(static fn (Release $release): string => $release->version, $releases));
        // Left out in the minified data, so inherited from the version before.
        self::assertSame('>=6.7.0.0 <6.8.0.0', $releases[2]->shopwareConstraint);
        self::assertSame(str_repeat('c', 40), $releases[2]->reference);
    }

    public function testUnsetRemovesAnInheritedKey(): void
    {
        $releases = PackagistMetadata::releases(self::metadata([
            self::version('7.1.0', 'a', '>=6.7.0.0 <6.8.0.0'),
            [ 'version' => '7.0.0', 'source' => self::source('b'), 'require' => '__unset' ],
        ]), self::PACKAGE);

        self::assertSame([ '7.1.0' ], array_map(static fn (Release $release): string => $release->version, $releases));
    }

    public function testSkipsPreReleasesAndUnsafeValues(): void
    {
        $releases = PackagistMetadata::releases(self::metadata([
            self::version('7.1.0-rc1', 'a', '>=6.7.0.0'),
            self::version('7.0.1/../../x', 'b', '>=6.7.0.0'),
            [ ...self::version('7.0.1', 'c', '>=6.7.0.0'), 'source' => [ 'reference' => 'main' ] ],
            self::version('dev-main', 'd', '>=6.7.0.0'),
            self::version('7.0.0', 'e', '>=6.7.0.0'),
        ]), self::PACKAGE);

        self::assertSame([ '7.0.0' ], array_map(static fn (Release $release): string => $release->version, $releases));
    }

    public function testReadsUnminifiedMetadataWithoutInheritingKeys(): void
    {
        $releases = PackagistMetadata::releases([
            'packages' => [ self::PACKAGE => [
                self::version('7.1.0', 'a', '>=6.7.0.0'),
                [ 'version' => '7.0.0', 'source' => self::source('b') ],
            ] ],
        ], self::PACKAGE);

        self::assertCount(1, $releases);
    }

    public function testReturnsNothingForMissingPackage(): void
    {
        self::assertSame([], PackagistMetadata::releases([ 'packages' => [] ], self::PACKAGE));
        self::assertSame([], PackagistMetadata::releases([], self::PACKAGE));
    }

    public function testLatestForPicksTheNewestReleaseThatSupportsTheShopwareVersion(): void
    {
        $releases = [
            new Release('8.0.0', str_repeat('a', 40), '>=6.8.0.0 <6.9.0.0'),
            new Release('7.2.0', str_repeat('b', 40), 'not a constraint'),
            new Release('7.1.0', str_repeat('c', 40), '>=6.7.0.0 <6.8.0.0'),
            new Release('7.0.0', str_repeat('d', 40), '>=6.7.0.0 <6.8.0.0'),
        ];

        self::assertSame('7.1.0', PackagistMetadata::latestFor($releases, '6.7.2.2')?->version);
        self::assertSame('8.0.0', PackagistMetadata::latestFor($releases, '6.8.0.0')?->version);
        self::assertNull(PackagistMetadata::latestFor($releases, '6.6.10.0'));
    }

    public function testBetweenReturnsTheVersionsAfterTheInstalledOneUpToTheLatest(): void
    {
        $releases = [
            new Release('8.0.0', str_repeat('a', 40), '>=6.8.0.0'),
            new Release('7.2.0', str_repeat('b', 40), '>=6.7.0.0'),
            new Release('7.1.0', str_repeat('c', 40), '>=6.7.0.0'),
            new Release('7.0.0', str_repeat('d', 40), '>=6.7.0.0'),
        ];

        $between = PackagistMetadata::between($releases, '7.0.0', $releases[1]);

        self::assertSame([ '7.2.0', '7.1.0' ], array_map(static fn (Release $release): string => $release->version, $between));
    }

    /**
     * @param list<array<string, mixed>> $versions
     *
     * @return array<string, mixed>
     */
    private static function metadata(array $versions): array
    {
        return [ 'minified' => 'composer/2.0', 'packages' => [ self::PACKAGE => $versions ] ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function version(string $version, string $reference, string $constraint): array
    {
        return [
            'version' => $version,
            'source'  => self::source($reference),
            'require' => [ 'shopware/core' => $constraint ],
        ];
    }

    /**
     * @return array<string, string>
     */
    private static function source(string $reference): array
    {
        return [ 'type' => 'git', 'reference' => str_repeat($reference, 40) ];
    }
}
