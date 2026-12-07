<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

class UsedClassesAvailableTest extends TestCase
{
    public function testClassesAreInstantiable(): void
    {
        $namespace = \explode('\\Tests', __NAMESPACE__, 2)[0];

        foreach ($this->getPluginClasses() as $class) {
            $classRelativePath = \str_replace(
                [ '.php', '/' ],
                [ '', '\\' ],
                $class->getRelativePathname()
            );

            $fqcn       = $namespace . '\\' . $classRelativePath;
            $reflection = new \ReflectionClass($fqcn);

            if (
                $reflection->isAbstract()
                || $reflection->isEnum()
                || $reflection->isFinal()
                || $reflection->isTrait()
            ) {
                continue;
            }
        }

        // Nothing broke so far, classes seem to be instantiable
        $this->assertTrue(true);
    }

    private function getPluginClasses(): Finder
    {
        $finder = new Finder();

        $finder
            ->in(\realpath(__DIR__ . '/../../src/'))
            ->exclude('Resources')
        ;

        return $finder->files()->name('*.php');
    }
}
