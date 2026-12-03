<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\UpdateCheck;

use Composer\Semver\Comparator;
use Doctrine\DBAL\Connection;
use PayoneCommercePlatform\Shopware6\Service\PluginConfigFactory;
use Psr\Log\LoggerInterface;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Checks whether a newer plugin version for the installed Shopware version is available.
 *
 * The plugin is not distributed through the Shopware Store, so Shopware itself never reports its updates. The
 * versions come from Packagist, the changelogs from the GitHub repository. The result is kept in the system
 * config, so the administration does not wait for the check on every page load.
 */
final class UpdateChecker
{
    public const STORAGE_KEY = 'PayoneCommercePlatform.updateCheck';

    public const PACKAGE = 'payone-gmbh/pcp-shopware-6';

    public const REPOSITORY = 'PAYONE-GmbH/PAYONE-Commerce-Platform-shopware-6-Plugin';

    /** The changelog languages: locale of the administration => directory in changelog/. */
    public const LANGUAGES = [ 'de-DE' => 'de', 'en-GB' => 'en' ];

    /** A stored result older than this is renewed when the administration asks for it. */
    public const MAX_AGE = 86400;

    private const PLUGIN_NAME = 'PayoneCommercePlatform';

    private const METADATA_URL = 'https://repo.packagist.org/p2/%s.json';

    private const CHANGELOG_URL = 'https://raw.githubusercontent.com/%s/%s/changelog/%s/%s.md';

    private const RELEASE_URL = 'https://github.com/%s/releases/tag/%s';

    /** Keeps the number of changelog requests small when a shop skipped many versions. */
    private const MAX_CHANGELOG_VERSIONS = 10;

    private const MAX_RESPONSE_SIZE = 2097152;

    private const NO_UPDATE = [ 'latestVersion' => null, 'releaseUrl' => null, 'changelog' => [] ];

    private const REQUEST_OPTIONS = [
        'timeout'      => 3,
        'max_duration' => 5,
        'headers'      => [ 'User-Agent' => 'PayoneCommercePlatform-Shopware6-UpdateCheck' ],
    ];

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly SystemConfigService $systemConfig,
        private readonly Connection $connection,
        private readonly PluginConfigFactory $configFactory,
        private readonly LoggerInterface $logger,
        private readonly string $shopwareVersion,
    ) {
    }

    public function isEnabled(): bool
    {
        return $this->configFactory->create()->isUpdateCheck();
    }

    /**
     * Asks Packagist and GitHub and stores the result. Failures are only logged.
     */
    public function check(): void
    {
        if (!$this->isEnabled()) {
            return;
        }
        $installed = $this->installedVersion();
        $update    = self::NO_UPDATE;

        try {
            if (null !== $installed) {
                $update = $this->lookUp($installed);
            }
        } catch (\Throwable $error) {
            $this->logger->warning('PAYONE update check failed.', [
                'exception_class' => $error::class,
                'message'         => $error->getMessage(),
            ]);
            // Keeps a known update visible; the check is repeated after MAX_AGE, not on every page load.
            $previous = $this->stored();

            if (null !== $previous && $previous['installedVersion'] === $installed) {
                $update = [
                    'latestVersion' => $previous['latestVersion'],
                    'releaseUrl'    => $previous['releaseUrl'],
                    'changelog'     => $previous['changelog'],
                ];
            }
        }
        $this->systemConfig->set(self::STORAGE_KEY, [
            'checkedAt'        => time(),
            'installedVersion' => $installed,
            'latestVersion'    => $update['latestVersion'],
            'releaseUrl'       => $update['releaseUrl'],
            'changelog'        => $update['changelog'],
        ]);
    }

    /**
     * The update the administration shows, renewing the stored result when it is outdated (for example because
     * no scheduled tasks run in the shop).
     *
     * @return array{
     *     enabled: bool,
     *     installedVersion: string|null,
     *     latestVersion: string|null,
     *     releaseUrl: string|null,
     *     changelog: array<array-key, mixed>
     * }
     */
    public function status(): array
    {
        $enabled   = $this->isEnabled();
        $installed = $this->installedVersion();
        $update    = self::NO_UPDATE;

        if ($enabled && null !== $installed) {
            $stored = $this->stored();

            if (null === $stored
                || $stored['checkedAt'] < time() - self::MAX_AGE
                || $stored['installedVersion'] !== $installed
            ) {
                $this->check();
                $stored = $this->stored();
            }

            // The stored result lives in system_config, which other admins can write. The release URL is
            // therefore always built from the constant and a strictly checked version, never read back.
            if (null !== $stored
                && null !== $stored['latestVersion']
                && preg_match('/^\d+\.\d+\.\d+\z/', $stored['latestVersion'])
                && Comparator::greaterThan($stored['latestVersion'], $installed)
            ) {
                $update = [
                    'latestVersion' => $stored['latestVersion'],
                    'releaseUrl'    => \sprintf(self::RELEASE_URL, self::REPOSITORY, $stored['latestVersion']),
                    'changelog'     => $stored['changelog'],
                ];
            }
        }

        return [
            'enabled'          => $enabled,
            'installedVersion' => $installed,
            'latestVersion'    => $update['latestVersion'],
            'releaseUrl'       => $update['releaseUrl'],
            'changelog'        => $update['changelog'],
        ];
    }

    /**
     * @return array{latestVersion: string|null, releaseUrl: string|null, changelog: array<array-key, mixed>}
     */
    private function lookUp(string $installed): array
    {
        $metadata = $this->fetchJson(\sprintf(self::METADATA_URL, self::PACKAGE));
        $releases = PackagistMetadata::releases($metadata, self::PACKAGE);
        $latest   = PackagistMetadata::latestFor($releases, $this->shopwareVersion);

        if (null === $latest || !Comparator::greaterThan($latest->version, $installed)) {
            return self::NO_UPDATE;
        }

        return [
            'latestVersion' => $latest->version,
            'releaseUrl'    => \sprintf(self::RELEASE_URL, self::REPOSITORY, $latest->version),
            'changelog'     => $this->changelogs(
                \array_slice(PackagistMetadata::between($releases, $installed, $latest), 0, self::MAX_CHANGELOG_VERSIONS),
                $latest,
            ),
        ];
    }

    /**
     * The changelog files of all given versions, read from the commit of the newest one. A missing or broken
     * file only leaves out that version.
     *
     * @param list<Release> $releases
     *
     * @return array<string, list<array{version: string, lines: list<array{type: string, text: string}>}>>
     */
    private function changelogs(array $releases, Release $latest): array
    {
        $responses = [];

        // All requests are started before the first one is read, so they run in parallel.
        foreach (self::LANGUAGES as $locale => $directory) {
            foreach ($releases as $release) {
                $responses[$locale][$release->version] = $this->httpClient->request(
                    'GET',
                    \sprintf(self::CHANGELOG_URL, self::REPOSITORY, $latest->reference, $directory, $release->version),
                    self::REQUEST_OPTIONS,
                );
            }
        }
        $changelogs = [];

        foreach ($responses as $locale => $versions) {
            $changelogs[$locale] = [];

            foreach ($versions as $version => $response) {
                $content = $this->content($response);
                $lines   = null === $content ? [] : ChangelogParser::parse($content, $version);

                if ([] !== $lines) {
                    $changelogs[$locale][] = [ 'version' => $version, 'lines' => $lines ];
                }
            }
        }

        return $changelogs;
    }

    /**
     * @return array<array-key, mixed>
     */
    private function fetchJson(string $url): array
    {
        $response = $this->httpClient->request('GET', $url, self::REQUEST_OPTIONS);
        $content  = $response->getContent();

        if (\strlen($content) > self::MAX_RESPONSE_SIZE) {
            throw new \RuntimeException('The Packagist metadata is too large.');
        }
        $data = json_decode($content, true, 64, \JSON_THROW_ON_ERROR);

        if (!\is_array($data)) {
            throw new \RuntimeException('The Packagist metadata is not an object.');
        }

        return $data;
    }

    private function content(ResponseInterface $response): string|null
    {
        try {
            if (200 !== $response->getStatusCode()) {
                return null;
            }
            $content = $response->getContent();
        } catch (\Throwable $error) {
            $this->logger->info('PAYONE update check could not load a changelog.', [ 'exception_class' => $error::class ]);

            return null;
        }

        return \strlen($content) > self::MAX_RESPONSE_SIZE ? null : $content;
    }

    private function installedVersion(): string|null
    {
        /** @var mixed $version */
        $version = $this->connection->fetchOne('SELECT `version` FROM `plugin` WHERE `name` = :name', [ 'name' => self::PLUGIN_NAME ]);

        return \is_string($version) && '' !== $version ? $version : null;
    }

    /**
     * @return array{
     *     checkedAt: int,
     *     installedVersion: string|null,
     *     latestVersion: string|null,
     *     releaseUrl: string|null,
     *     changelog: array<array-key, mixed>
     * }|null
     */
    private function stored(): array|null
    {
        /** @var mixed $stored */
        $stored = $this->systemConfig->get(self::STORAGE_KEY);

        if (!\is_array($stored)) {
            return null;
        }
        $checkedAt = $stored['checkedAt'] ?? null;
        /** @var mixed $installed */
        $installed = $stored['installedVersion'] ?? null;
        /** @var mixed $latest */
        $latest = $stored['latestVersion'] ?? null;
        /** @var mixed $url */
        $url = $stored['releaseUrl'] ?? null;
        /** @var mixed $changelog */
        $changelog = $stored['changelog'] ?? null;

        if (!\is_int($checkedAt)) {
            return null;
        }

        return [
            'checkedAt'        => $checkedAt,
            'installedVersion' => \is_string($installed) ? $installed : null,
            'latestVersion'    => \is_string($latest) ? $latest : null,
            'releaseUrl'       => \is_string($url) ? $url : null,
            'changelog'        => \is_array($changelog) ? $changelog : [],
        ];
    }
}
