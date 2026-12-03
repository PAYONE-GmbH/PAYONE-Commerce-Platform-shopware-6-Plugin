<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6;

use Composer\Autoload\ClassLoader;
use Doctrine\DBAL\Connection;
use League\Flysystem\FilesystemOperator;
use NetInventors\Shopware6PluginInstaller\Database\DatabaseUninstaller;
use NetInventors\Shopware6PluginInstaller\FlowBuilder\FlowBuilderInstaller;
use NetInventors\Shopware6PluginInstaller\FlowBuilder\FlowBuilderUninstaller;
use NetInventors\Shopware6PluginInstaller\FlowBuilder\FlowBuilderUpdater;
use NetInventors\Shopware6PluginInstaller\MailTemplate\MailTemplateInstaller;
use NetInventors\Shopware6PluginInstaller\MailTemplate\MailTemplateUninstaller;
use NetInventors\Shopware6PluginInstaller\MailTemplate\MailTemplateUpdater;
use NetInventors\Shopware6PluginInstaller\PluginInstaller;
use NetInventors\Shopware6PluginInstaller\PluginUninstaller;
use NetInventors\Shopware6PluginInstaller\PluginUpdater;
use PayoneCommercePlatform\Shopware6\Controller\UpdateCheckController;
use PayoneCommercePlatform\Shopware6\Installer\PaymentMethodInstaller;
use PayoneCommercePlatform\Shopware6\Installer\PaymentMethodUninstaller;
use PayoneCommercePlatform\Shopware6\Installer\PaymentMethodUpdater;
use PayoneCommercePlatform\Shopware6\UpdateCheck\UpdateChecker;
use Shopware\Core\Framework\Plugin;
use Shopware\Core\Framework\Plugin\Context\ActivateContext;
use Shopware\Core\Framework\Plugin\Context\DeactivateContext;
use Shopware\Core\Framework\Plugin\Context\InstallContext;
use Shopware\Core\Framework\Plugin\Context\UninstallContext;
use Shopware\Core\Framework\Plugin\Context\UpdateContext;
use Shopware\Core\Framework\Plugin\KernelPluginLoader\KernelPluginLoader;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Filesystem\Path;

final class PayoneCommercePlatform extends Plugin
{
    private const FALLBACK_ISO_CODE = 'en-GB';

    private ClassLoader|null $classLoader = null;

    private PluginInstaller|null $installer = null;

    private PluginUpdater|null $updater = null;

    private PluginUninstaller|null $uninstaller = null;

    #[\Override]
    public function install(InstallContext $installContext): void
    {
        parent::install($installContext);
        $this->injectAutoloader(
            'netinventors/shopware6-plugin-installer',
            'NetInventors\Shopware6PluginInstaller\\',
        );
        $this->getPluginInstaller()->install($installContext);
    }

    #[\Override]
    public function postInstall(InstallContext $installContext): void
    {
        parent::postInstall($installContext);
        $this->injectAutoloader(
            'netinventors/shopware6-plugin-installer',
            'NetInventors\Shopware6PluginInstaller\\',
        );
        $this->getPluginInstaller()->postInstall($installContext);
    }

    #[\Override]
    public function update(UpdateContext $updateContext): void
    {
        parent::update($updateContext);
        $this->injectAutoloader(
            'netinventors/shopware6-plugin-installer',
            'NetInventors\Shopware6PluginInstaller\\',
        );
        $this->getPluginUpdater()->update($updateContext);
    }

    #[\Override]
    public function postUpdate(UpdateContext $updateContext): void
    {
        parent::postUpdate($updateContext);
        $this->injectAutoloader(
            'netinventors/shopware6-plugin-installer',
            'NetInventors\Shopware6PluginInstaller\\',
        );
        $this->getPluginUpdater()->postUpdate($updateContext);
    }

    #[\Override]
    public function uninstall(UninstallContext $uninstallContext): void
    {
        parent::uninstall($uninstallContext);

        if (!$uninstallContext->keepUserData()) {
            $connection = $this->getContainer()->get(Connection::class);

            if (!$connection instanceof Connection) {
                throw new \RuntimeException('Missing database connection.');
            }

            foreach ([
                'aftersales_queue',
                'operation',
                'webhook',
                'transaction',
            ] as $table) {
                $connection->executeStatement('DROP TABLE IF EXISTS `payone_commerce_platform_' . $table . '`');
            }
            // Not part of config.xml, so Shopware does not remove it with the plugin configuration.
            $connection->executeStatement(
                'DELETE FROM `system_config` WHERE `configuration_key` = :key',
                [ 'key' => UpdateChecker::STORAGE_KEY ],
            );
            $connection->executeStatement(
                'DELETE FROM `user_config` WHERE `key` = :key',
                [ 'key' => UpdateCheckController::USER_CONFIG_KEY ],
            );
            // The profile table is dropped without DAL events, so the Apple Pay certificates and keys go here.
            $files = $this->getContainer()->get('shopware.filesystem.private');

            if ($files instanceof FilesystemOperator) {
                $files->deleteDirectory('payone-commerce-platform');
            }
        }
        $this->getPluginUninstaller()->uninstall($uninstallContext);
    }

    #[\Override]
    public function activate(ActivateContext $activateContext): void
    {
        parent::activate($activateContext);
        $this->getPluginInstaller()->activate($activateContext);
    }

    #[\Override]
    public function deactivate(DeactivateContext $deactivateContext): void
    {
        parent::deactivate($deactivateContext);
        $this->getPluginUninstaller()->deactivate($deactivateContext);
    }

    #[\Override]
    public function executeComposerCommands(): bool
    {
        return true;
    }

    private function getContainer(): ContainerInterface
    {
        return $this->container ?? throw new \RuntimeException('Container must be initialized.');
    }

    private function getPluginInstaller(): PluginInstaller
    {
        if (null !== $this->installer) {
            return $this->installer;
        }
        $this->installer = new PluginInstaller();
        $container       = $this->getContainer();
        $this->installer->registerInstaller(
            new MailTemplateInstaller(
                $container,
                __DIR__,
                self::FALLBACK_ISO_CODE,
            ),
        );
        $this->installer->registerInstaller(new FlowBuilderInstaller($container, __DIR__));
        $this->installer->registerInstaller(
            new PaymentMethodInstaller(
                $container,
                __DIR__,
                self::FALLBACK_ISO_CODE,
            ),
        );

        return $this->installer;
    }

    private function getPluginUpdater(): PluginUpdater
    {
        if (null !== $this->updater) {
            return $this->updater;
        }
        $this->updater = new PluginUpdater();
        $container     = $this->getContainer();
        $this->updater->registerUpdater(
            new MailTemplateUpdater(
                $container,
                __DIR__,
                self::FALLBACK_ISO_CODE,
            ),
        );
        $this->updater->registerUpdater(new FlowBuilderUpdater($container, __DIR__));
        $this->updater->registerUpdater(
            new PaymentMethodUpdater(
                $container,
                __DIR__,
                self::FALLBACK_ISO_CODE,
            ),
        );

        return $this->updater;
    }

    private function getPluginUninstaller(): PluginUninstaller
    {
        if (null !== $this->uninstaller) {
            return $this->uninstaller;
        }
        $this->uninstaller = new PluginUninstaller();
        $container         = $this->getContainer();
        $this->uninstaller->registerUninstaller(
            new DatabaseUninstaller(
                $container,
                __NAMESPACE__,
                __DIR__,
            ),
        );
        $this->uninstaller->registerUninstaller(new FlowBuilderUninstaller($container, __DIR__));
        $this->uninstaller->registerUninstaller(new MailTemplateUninstaller($container, __DIR__));
        $this->uninstaller->registerUninstaller(new PaymentMethodUninstaller($container, __DIR__));

        return $this->uninstaller;
    }

    private function injectAutoloader(
        string $packageName,
        string $psr4Prefix,
        string $path = 'src',
    ): void {
        $classLoader = $this->getClassLoader();

        if (isset($classLoader->getPrefixesPsr4()[$psr4Prefix])) {
            return;
        }
        $projectDir = $this->getContainer()->getParameter('kernel.project_dir');

        if (!\is_string($projectDir)) {
            throw new \RuntimeException('Container parameter kernel.project_dir is not a string.');
        }
        $classLoader->addPsr4(
            $psr4Prefix,
            Path::join(
                $projectDir,
                'vendor',
                $packageName,
                $path,
            ),
        );
    }

    private function getClassLoader(): ClassLoader
    {
        if (null !== $this->classLoader) {
            return $this->classLoader;
        }
        /** @var KernelPluginLoader $pluginLoader */
        $pluginLoader = $this->getContainer()->get(KernelPluginLoader::class);

        return $this->classLoader = $pluginLoader->getClassLoader();
    }
}
