<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Tests\Unit;

use Doctrine\DBAL\Connection;
use PayoneCommercePlatform\Shopware6\Service\PluginConfigFactory;
use PayoneCommercePlatform\Shopware6\UpdateCheck\UpdateChecker;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpFoundation\RequestStack;

class UpdateCheckerTest extends TestCase
{
    private const REFERENCE = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

    /** @var array<string, mixed> */
    private array $systemConfig = [];

    /** @var list<string> */
    private array $requested = [];

    private string $installedVersion = '7.0.0';

    protected function setUp(): void
    {
        parent::setUp();
        $this->systemConfig = [ PluginConfigFactory::CONFIG_DOMAIN => [] ];
        $this->requested    = [];
    }

    public function testFindsTheNewestCompatibleVersionWithItsChangelogs(): void
    {
        $status = $this->checker($this->packagist())->status();

        self::assertTrue($status['enabled']);
        self::assertSame('7.0.0', $status['installedVersion']);
        self::assertSame('7.1.0', $status['latestVersion'], 'The 8.0.0 release needs Shopware 6.8.');
        self::assertSame('https://github.com/' . UpdateChecker::REPOSITORY . '/releases/tag/7.1.0', $status['releaseUrl']);
        self::assertSame([ '7.1.0', '7.0.1' ], array_column($status['changelog']['de-DE'], 'version'));
        self::assertSame('Neu in 7.1.0', $status['changelog']['de-DE'][0]['lines'][0]['text']);
        self::assertSame('New in 7.1.0', $status['changelog']['en-GB'][0]['lines'][0]['text']);
        self::assertContains(
            'https://raw.githubusercontent.com/' . UpdateChecker::REPOSITORY . '/' . self::REFERENCE . '/changelog/de/7.0.1.md',
            $this->requested,
            'All changelogs are read from the commit of the newest version.',
        );
    }

    public function testReportsNoUpdateWhenTheNewestCompatibleVersionIsInstalled(): void
    {
        $this->installedVersion = '7.1.0';
        $status                 = $this->checker($this->packagist())->status();

        self::assertNull($status['latestVersion']);
        self::assertSame([], $status['changelog']);
    }

    public function testSkipsAMissingChangelogFile(): void
    {
        $status = $this->checker($this->packagist(missing: 'changelog/en/7.0.1.md'))->status();

        self::assertSame([ '7.1.0' ], array_column($status['changelog']['en-GB'], 'version'));
        self::assertSame([ '7.1.0', '7.0.1' ], array_column($status['changelog']['de-DE'], 'version'));
    }

    public function testDoesNothingWhenSwitchedOff(): void
    {
        $this->systemConfig[PluginConfigFactory::CONFIG_DOMAIN] = [ 'updateCheck' => false ];
        $checker                                                = $this->checker($this->packagist());

        $checker->check();
        $status = $checker->status();

        self::assertFalse($status['enabled']);
        self::assertNull($status['latestVersion']);
        self::assertSame([], $this->requested, 'No request may leave the shop when the check is switched off.');
        self::assertArrayNotHasKey(UpdateChecker::STORAGE_KEY, $this->systemConfig);
    }

    public function testAFailedCheckIsStoredAndNotRepeatedOnEveryCall(): void
    {
        $checker = $this->checker(static fn (): MockResponse => throw new TransportException('Timeout'));

        self::assertNull($checker->status()['latestVersion']);
        self::assertCount(1, $this->requested);
        self::assertIsArray($this->systemConfig[UpdateChecker::STORAGE_KEY] ?? null);

        $checker->status();
        self::assertCount(1, $this->requested, 'The failure is remembered until the stored result is outdated.');
    }

    public function testAFailedCheckKeepsAKnownUpdate(): void
    {
        $this->checker($this->packagist())->check();
        $this->requested = [];

        $failing = $this->checker(static fn (): MockResponse => new MockResponse('', [ 'http_code' => 500 ]));
        $failing->check();

        self::assertSame('7.1.0', $failing->status()['latestVersion']);
    }

    public function testUsesAFreshStoredResultWithoutRequests(): void
    {
        $this->checker($this->packagist())->check();
        $this->requested = [];

        self::assertSame('7.1.0', $this->checker($this->packagist())->status()['latestVersion']);
        self::assertSame([], $this->requested);
    }

    public function testATamperedStoredResultCannotInjectTheReleaseUrl(): void
    {
        $this->checker($this->packagist())->check();
        // Anyone who can write system_config can change the stored result.
        $this->systemConfig[UpdateChecker::STORAGE_KEY]['releaseUrl'] = 'javascript:alert(1)';

        $status = $this->checker($this->packagist())->status();
        self::assertSame('https://github.com/' . UpdateChecker::REPOSITORY . '/releases/tag/7.1.0', $status['releaseUrl']);

        $this->systemConfig[UpdateChecker::STORAGE_KEY]['latestVersion'] = '9.0.0/../../evil';
        self::assertNull($this->checker($this->packagist())->status()['releaseUrl']);
    }

    public function testChecksAgainWhenTheStoredResultIsOutdatedOrTheInstalledVersionChanged(): void
    {
        $this->checker($this->packagist())->check();
        $this->requested = [];

        $this->installedVersion = '7.1.0';
        self::assertNull($this->checker($this->packagist())->status()['latestVersion']);
        self::assertNotSame([], $this->requested);

        $this->requested = [];
        /** @var array<string, mixed> $stored */
        $stored                                         = $this->systemConfig[UpdateChecker::STORAGE_KEY];
        $stored['checkedAt']                            = time() - UpdateChecker::MAX_AGE - 1;
        $this->systemConfig[UpdateChecker::STORAGE_KEY] = $stored;
        $this->checker($this->packagist())->status();
        self::assertNotSame([], $this->requested);
    }

    /**
     * @param callable(string, string): MockResponse $responder
     */
    private function checker(callable $responder): UpdateChecker
    {
        $systemConfig = $this->createMock(SystemConfigService::class);
        $systemConfig->method('get')->willReturnCallback(fn (string $key): mixed => $this->systemConfig[$key] ?? null);
        $systemConfig->method('set')->willReturnCallback(function (string $key, mixed $value): void {
            $this->systemConfig[$key] = $value;
        });
        $connection = $this->createMock(Connection::class);
        $connection->method('fetchOne')->willReturnCallback(fn (): string => $this->installedVersion);

        $httpClient = new MockHttpClient(function (string $method, string $url) use ($responder): MockResponse {
            $this->requested[] = $url;

            return $responder($method, $url);
        });

        return new UpdateChecker(
            $httpClient,
            $systemConfig,
            $connection,
            new PluginConfigFactory($systemConfig, new RequestStack()),
            new NullLogger(),
            '6.7.2.2',
        );
    }

    /**
     * @return callable(string, string): MockResponse
     */
    private function packagist(string|null $missing = null): callable
    {
        $metadata = json_encode([
            'minified' => 'composer/2.0',
            'packages' => [ UpdateChecker::PACKAGE => [
                [
                    'version' => '8.0.0',
                    'source'  => [ 'type' => 'git', 'reference' => str_repeat('b', 40) ],
                    'require' => [ 'shopware/core' => '>=6.8.0.0 <6.9.0.0' ],
                ],
                [
                    'version' => '7.1.0',
                    'source'  => [ 'type' => 'git', 'reference' => self::REFERENCE ],
                    'require' => [ 'shopware/core' => '>=6.7.0.0 <6.8.0.0' ],
                ],
                [ 'version' => '7.1.0-rc1', 'source' => [ 'type' => 'git', 'reference' => str_repeat('c', 40) ] ],
                [ 'version' => '7.0.1', 'source' => [ 'type' => 'git', 'reference' => str_repeat('d', 40) ] ],
                [ 'version' => '7.0.0', 'source' => [ 'type' => 'git', 'reference' => str_repeat('e', 40) ] ],
            ] ],
        ], \JSON_THROW_ON_ERROR);

        return static function (string $method, string $url) use ($metadata, $missing): MockResponse {
            if (str_starts_with($url, 'https://repo.packagist.org/')) {
                return new MockResponse($metadata);
            }

            if (null !== $missing && str_ends_with($url, $missing)) {
                return new MockResponse('404: Not Found', [ 'http_code' => 404 ]);
            }

            if (preg_match('#/changelog/(de|en)/(\d+\.\d+\.\d+)\.md$#', $url, $match)) {
                $text = 'de' === $match[1] ? 'Neu in ' : 'New in ';

                return new MockResponse(\sprintf("# %s\n\n- %s%s\n", $match[2], $text, $match[2]));
            }

            return new MockResponse('', [ 'http_code' => 404 ]);
        };
    }
}
