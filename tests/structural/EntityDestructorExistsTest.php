<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Tests\Structural;

use NetInventors\Shopware6PluginInstaller\Database\EntityDefinitionDestructorInterface;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Framework\DataAbstractionLayer\EntityDefinition;
use Symfony\Component\Finder\Finder;

class EntityDestructorExistsTest extends TestCase
{
    public function testTableDestructorExists(): void
    {
        $namespace = \str_replace('\Tests', '', __NAMESPACE__);

        foreach ($this->getPluginClasses() as $class) {
            $classRelativePath = \str_replace(
                [ '.php', '/' ],
                [ '', '\\' ],
                $class->getRelativePathname()
            );

            $fqcn = $namespace . '\\' . $classRelativePath;

            if (!\is_subclass_of($fqcn, EntityDefinition::class)) {
                continue;
            }

            $this->assertTrue(
                \class_exists($fqcn . 'Destructor'),
                \sprintf(
                    'Destructor class "%s" not exists for "%s".',
                    $classRelativePath . 'Destructor',
                    $classRelativePath,
                )
            );

            $this->assertTrue(
                \is_subclass_of($fqcn . 'Destructor', EntityDefinitionDestructorInterface::class),
                \sprintf(
                    'Destructor class "%s" not implements interface "%s".',
                    $classRelativePath . 'Destructor',
                    EntityDefinitionDestructorInterface::class,
                ),
            );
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
