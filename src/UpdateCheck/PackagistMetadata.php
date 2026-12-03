<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\UpdateCheck;

use Composer\Semver\Comparator;
use Composer\Semver\Semver;

/**
 * Reads the stable releases of the plugin from the Packagist metadata (repo.packagist.org/p2/<package>.json).
 */
final class PackagistMetadata
{
    private const MINIFIED = 'composer/2.0';

    /** Only plain versions: no pre-releases, and nothing that could leave the path of a changelog URL. */
    private const VERSION_PATTERN = '/^\d+\.\d+\.\d+\z/';

    private const REFERENCE_PATTERN = '/^[0-9a-f]{40}\z/';

    /**
     * @param array<array-key, mixed> $metadata
     *
     * @return list<Release> newest first
     */
    public static function releases(array $metadata, string $package): array
    {
        $versions = $metadata['packages'][$package] ?? null;

        if (!\is_array($versions)) {
            return [];
        }

        if (self::MINIFIED === ($metadata['minified'] ?? null)) {
            $versions = self::expand($versions);
        }
        $releases = [];

        /** @var mixed $version */
        foreach ($versions as $version) {
            $release = \is_array($version) ? self::release($version) : null;

            if (null !== $release) {
                $releases[] = $release;
            }
        }
        usort($releases, static fn (Release $a, Release $b): int => version_compare($b->version, $a->version));

        return $releases;
    }

    /**
     * The newest release that supports the given Shopware version.
     *
     * @param list<Release> $releases
     */
    public static function latestFor(array $releases, string $shopwareVersion): Release|null
    {
        foreach ($releases as $release) {
            try {
                if (Semver::satisfies($shopwareVersion, $release->shopwareConstraint)) {
                    return $release;
                }
            } catch (\UnexpectedValueException) {
                // An unparsable constraint is treated as incompatible.
            }
        }

        return null;
    }

    /**
     * The releases after the installed version up to and including the given one, newest first.
     *
     * @param list<Release> $releases
     *
     * @return list<Release>
     */
    public static function between(array $releases, string $installedVersion, Release $latest): array
    {
        return array_values(array_filter(
            $releases,
            static fn (Release $release): bool => Comparator::greaterThan($release->version, $installedVersion)
                && Comparator::lessThanOrEqualTo($release->version, $latest->version),
        ));
    }

    /**
     * Packagist leaves out every key that is the same as in the version before; "__unset" removes a key.
     *
     * @param array<array-key, mixed> $versions
     *
     * @return list<array<array-key, mixed>>
     */
    private static function expand(array $versions): array
    {
        $expanded = [];
        $previous = [];

        foreach ($versions as $version) {
            if (!\is_array($version)) {
                continue;
            }

            /** @var mixed $value */
            foreach ($version as $key => $value) {
                if ('__unset' === $value) {
                    unset($previous[$key]);

                    continue;
                }
                /** @psalm-suppress MixedAssignment Untyped until release() checks the fields it needs. */
                $previous[$key] = $value;
            }
            $expanded[] = $previous;
        }

        return $expanded;
    }

    /**
     * @param array<array-key, mixed> $version
     */
    private static function release(array $version): Release|null
    {
        $number     = $version['version'] ?? null;
        $reference  = $version['source']['reference'] ?? null;
        $constraint = $version['require']['shopware/core'] ?? null;

        if (!\is_string($number) || !\is_string($reference) || !\is_string($constraint)) {
            return null;
        }

        if (!preg_match(self::VERSION_PATTERN, $number) || !preg_match(self::REFERENCE_PATTERN, $reference)) {
            return null;
        }

        return new Release($number, $reference, $constraint);
    }
}
