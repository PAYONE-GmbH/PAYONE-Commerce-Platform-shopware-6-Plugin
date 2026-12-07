<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Tests\Structural;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

final class PayoneSdkIsolationTest extends TestCase
{
    public function testSdkIsOnlyReferencedInsideTheIntegrationBoundary(): void
    {
        $sourceDirectory = \realpath(__DIR__ . '/../../src');
        self::assertIsString($sourceDirectory);

        $finder = (new Finder())
            ->files()
            ->in($sourceDirectory)
            ->name('*.php')
        ;

        $violations = [];
        foreach ($finder as $file) {
            $relativePath = $file->getRelativePathname();
            if (\str_starts_with($relativePath, 'Core/Payone/Adapter/Sdk/')
                || \str_starts_with($relativePath, 'Core/Payone/Mapper/')
            ) {
                continue;
            }

            if (\str_contains($file->getContents(), 'PayoneCommercePlatform\\Sdk\\')) {
                $violations[] = $relativePath;
            }
        }

        self::assertSame([], $violations, \sprintf(
            "PAYONE SDK references leaked outside Adapter/Sdk or Mapper:\n%s",
            \implode("\n", $violations),
        ));
    }
}
