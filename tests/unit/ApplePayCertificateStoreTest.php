<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Tests\Unit;

use League\Flysystem\Filesystem;
use League\Flysystem\InMemory\InMemoryFilesystemAdapter;
use PayoneCommercePlatform\Shopware6\Provider\ApplePay\ApplePayCertificateException;
use PayoneCommercePlatform\Shopware6\Provider\ApplePay\ApplePayCertificateStore;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem as LocalFilesystem;

class ApplePayCertificateStoreTest extends TestCase
{
    private const PROFILE = '0123456789abcdef0123456789abcdef';

    private Filesystem $filesystem;

    private ApplePayCertificateStore $store;

    protected function setUp(): void
    {
        $this->filesystem = new Filesystem(new InMemoryFilesystemAdapter());
        $this->store      = new ApplePayCertificateStore($this->filesystem, new LocalFilesystem(), 'test-app-secret');
    }

    public function testPemCertificateAndAMatchingKeyMakeTheProfileUsable(): void
    {
        [ $certificate, $key ] = ApplePayCertificateFactory::pair();
        $this->store->saveCertificate(self::PROFILE, $certificate);
        $this->store->savePrivateKey(self::PROFILE, $key, '');

        $status = $this->store->status(self::PROFILE);
        self::assertSame('merchant.de.example.shop', $status['certificate']['merchantIdentifier'] ?? null);
        self::assertFalse($status['certificate']['expired'] ?? true);
        self::assertTrue($status['privateKey']);
        self::assertTrue($status['matching']);
        self::assertTrue($this->store->isUsable(self::PROFILE));
    }

    public function testStatusNeverContainsCertificateOrKey(): void
    {
        [ $certificate, $key ] = ApplePayCertificateFactory::pair();
        $this->store->saveCertificate(self::PROFILE, $certificate);
        $this->store->savePrivateKey(self::PROFILE, $key, '');

        $json = json_encode($this->store->status(self::PROFILE), \JSON_THROW_ON_ERROR);
        self::assertStringNotContainsString('BEGIN', $json);
        self::assertStringNotContainsString(substr(ApplePayCertificateFactory::body($key), 0, 40), $json);
    }

    public function testAPassphraseIsOnlyNeededForTheUploadAndNotKept(): void
    {
        [ $certificate, $key ] = ApplePayCertificateFactory::pair('secret');
        $this->store->saveCertificate(self::PROFILE, $certificate);

        try {
            $this->store->savePrivateKey(self::PROFILE, $key, 'wrong');
            self::fail('A wrong passphrase must be rejected.');
        } catch (ApplePayCertificateException $error) {
            self::assertSame('invalidPassphrase', $error->getMessage());
        }
        $this->store->savePrivateKey(self::PROFILE, $key, 'secret');

        $stored = $this->filesystem->read('payone-commerce-platform/apple-pay/' . self::PROFILE . '/merchant_id.key');
        self::assertStringNotContainsString('ENCRYPTED', $stored);
        self::assertTrue($this->store->isUsable(self::PROFILE));
    }

    public function testThePrivateKeyIsEncryptedInTheFilesystem(): void
    {
        [ $certificate, $key ] = ApplePayCertificateFactory::pair();
        $this->store->saveCertificate(self::PROFILE, $certificate);
        $this->store->savePrivateKey(self::PROFILE, $key, '');
        $path = 'payone-commerce-platform/apple-pay/' . self::PROFILE . '/merchant_id.key';

        // Other parts of the shop can read the private filesystem, e.g. the import/export download.
        $stored = $this->filesystem->read($path);
        self::assertStringNotContainsString('PRIVATE KEY', $stored);
        self::assertStringNotContainsString(substr(ApplePayCertificateFactory::body($key), 0, 40), $stored);
        self::assertTrue($this->store->isUsable(self::PROFILE));

        // Without the APP_SECRET of this shop the file is worthless.
        $other = new ApplePayCertificateStore($this->filesystem, new LocalFilesystem(), 'another-app-secret');
        self::assertFalse($other->status(self::PROFILE)['privateKey']);
        self::assertFalse($other->isUsable(self::PROFILE));

        $this->filesystem->write($path, substr($stored, 0, -8) . 'AAAAAAA=');
        self::assertFalse($this->store->status(self::PROFILE)['privateKey']);
    }

    public function testOnlyAKeyEncryptedForThisProfileIsAccepted(): void
    {
        [ $certificate, $key ] = ApplePayCertificateFactory::pair();
        $other                 = 'fedcba9876543210fedcba9876543210';
        $path                  = static fn (string $profile, string $file): string => 'payone-commerce-platform/apple-pay/' . $profile . '/' . $file;
        $this->store->saveCertificate(self::PROFILE, $certificate);
        $this->store->savePrivateKey(self::PROFILE, $key, '');

        // Copied to another profile, e.g. by someone with write access to the private filesystem.
        $this->filesystem->write($path($other, 'merchant_id.pem'), $this->filesystem->read($path(self::PROFILE, 'merchant_id.pem')));
        $this->filesystem->write($path($other, 'merchant_id.key'), $this->filesystem->read($path(self::PROFILE, 'merchant_id.key')));
        self::assertFalse($this->store->status($other)['privateKey']);
        self::assertFalse($this->store->isUsable($other));

        // A planted plain key is not accepted either, and reading the status never writes.
        $this->filesystem->write($path(self::PROFILE, 'merchant_id.key'), $key);
        self::assertFalse($this->store->status(self::PROFILE)['privateKey']);
        self::assertFalse($this->store->isUsable(self::PROFILE));
        self::assertSame($key, $this->filesystem->read($path(self::PROFILE, 'merchant_id.key')));
    }

    public function testMismatchedOrExpiredPairsAreNotUsable(): void
    {
        [ $certificate ] = ApplePayCertificateFactory::pair();
        [ , $otherKey ]  = ApplePayCertificateFactory::pair();
        $this->store->saveCertificate(self::PROFILE, $certificate);
        $this->store->savePrivateKey(self::PROFILE, $otherKey, '');

        self::assertFalse($this->store->status(self::PROFILE)['matching']);
        self::assertFalse($this->store->isUsable(self::PROFILE));

        // Valid for zero days, so it expires the moment it is issued.
        [ $expired ] = ApplePayCertificateFactory::pair(days: 0);
        $this->expectExceptionMessage('certificateExpired');
        $this->store->saveCertificate(self::PROFILE, $expired);
    }

    public function testInvalidUploadsAreRejected(): void
    {
        foreach ([
            [ 'certificate', 'not a certificate', 'invalidCertificate' ],
            // Only PEM is accepted: the DER .cer from Apple has to be converted first.
            [ 'certificate', ApplePayCertificateFactory::der(ApplePayCertificateFactory::pair()[0]), 'invalidCertificate' ],
            [ 'certificate', '', 'invalidFile' ],
            [ 'certificate', str_repeat('A', 65537), 'invalidFile' ],
            [ 'privateKey', 'not a key', 'invalidPrivateKey' ],
        ] as [ $type, $content, $error ]) {
            try {
                'certificate' === $type
                    ? $this->store->saveCertificate(self::PROFILE, $content)
                    : $this->store->savePrivateKey(self::PROFILE, $content, '');
                self::fail(sprintf('%s upload "%s" must be rejected.', $type, substr($content, 0, 20)));
            } catch (ApplePayCertificateException $exception) {
                self::assertSame($error, $exception->getMessage());
            }
        }
        self::assertSame([], $this->filesystem->listContents('', true)->toArray());
    }

    public function testUploadsNamingAServerFileAreRejectedWithoutReadingIt(): void
    {
        [ $certificate, $key ] = ApplePayCertificateFactory::pair('secret');
        $local               = new LocalFilesystem();
        $directory           = sys_get_temp_dir() . '/pcp-apple-test-' . bin2hex(random_bytes(4));
        $local->dumpFile($directory . '/merchant_id.pem', $certificate);
        $local->dumpFile($directory . '/merchant_id.key', $key);

        try {
            foreach ([
                [ 'certificate', 'file://' . $directory . '/merchant_id.pem', '', 'invalidCertificate' ],
                [ 'privateKey', 'file://' . $directory . '/merchant_id.key', 'secret', 'invalidPrivateKey' ],
                [ 'privateKey', 'file://' . $directory . '/merchant_id.key', 'wrong', 'invalidPrivateKey' ],
                [ 'privateKey', 'file://' . $directory . '/missing.key', 'wrong', 'invalidPrivateKey' ],
            ] as [ $type, $content, $passphrase, $error ]) {
                try {
                    'certificate' === $type
                        ? $this->store->saveCertificate(self::PROFILE, $content)
                        : $this->store->savePrivateKey(self::PROFILE, $content, $passphrase);
                    self::fail(sprintf('%s upload "%s" must be rejected.', $type, $content));
                } catch (ApplePayCertificateException $exception) {
                    self::assertSame($error, $exception->getMessage());
                }
            }
        } finally {
            $local->remove($directory);
        }
        self::assertSame([], $this->filesystem->listContents('', true)->toArray());
    }

    public function testTextAroundThePemBlockIsIgnored(): void
    {
        [ $certificate, $key ] = ApplePayCertificateFactory::pair('secret');
        // What `openssl pkcs12 -in merchant_id.p12 -out ...` writes in front of each block.
        $this->store->saveCertificate(self::PROFILE, "Bag Attributes\n    friendlyName: Merchant ID\n" . $certificate);
        $this->store->savePrivateKey(self::PROFILE, "Bag Attributes\n    localKeyID: 01 02\nKey Attributes: <No Attributes>\n" . $key, 'secret');

        self::assertTrue($this->store->isUsable(self::PROFILE));
    }

    public function testLocalCopiesAreOwnerOnlyAndRemovedAfterUse(): void
    {
        [ $certificate, $key ] = ApplePayCertificateFactory::pair();
        $this->store->saveCertificate(self::PROFILE, $certificate);
        $this->store->savePrivateKey(self::PROFILE, $key, '');

        $paths = $this->store->withLocalFiles(self::PROFILE, static function (string $certificatePath, string $keyPath): array {
            self::assertSame(0o600, fileperms($keyPath) & 0o777);
            self::assertStringContainsString('BEGIN CERTIFICATE', (string) file_get_contents($certificatePath));

            return [ $certificatePath, $keyPath ];
        });

        self::assertFileDoesNotExist($paths[0]);
        self::assertFileDoesNotExist($paths[1]);
    }

    public function testFilesOfProfilesThatNoLongerExistAreRemoved(): void
    {
        [ $certificate, $key ] = ApplePayCertificateFactory::pair();
        $other               = 'fedcba9876543210fedcba9876543210';

        foreach ([ self::PROFILE, $other ] as $profileId) {
            $this->store->saveCertificate($profileId, $certificate);
            $this->store->savePrivateKey($profileId, $key, '');
        }

        // The other profile was deleted by the database together with its sales channel.
        $this->store->deleteOrphans([ self::PROFILE ]);

        self::assertTrue($this->store->isUsable(self::PROFILE));
        self::assertFalse($this->filesystem->directoryExists('payone-commerce-platform/apple-pay/' . $other));
    }

    public function testLocalCopiesLeftByAKilledProcessAreRemoved(): void
    {
        [ $certificate, $key ] = ApplePayCertificateFactory::pair();
        $this->store->saveCertificate(self::PROFILE, $certificate);
        $this->store->savePrivateKey(self::PROFILE, $key, '');
        $local = new LocalFilesystem();
        $stale = $local->tempnam(sys_get_temp_dir(), 'pcp-apple-');
        $fresh = $local->tempnam(sys_get_temp_dir(), 'pcp-apple-');
        $local->touch($stale, time() - 600);

        try {
            $this->store->withLocalFiles(self::PROFILE, static fn (): null => null);

            self::assertFileDoesNotExist($stale);
            // A copy of a validation that is still running stays.
            self::assertFileExists($fresh);
        } finally {
            $local->remove([ $stale, $fresh ]);
        }
    }

    public function testDeletingAProfileRemovesBothFilesAndForeignIdsAreRejected(): void
    {
        [ $certificate, $key ] = ApplePayCertificateFactory::pair();
        $this->store->saveCertificate(self::PROFILE, $certificate);
        $this->store->savePrivateKey(self::PROFILE, $key, '');
        $this->store->deleteAll(self::PROFILE);

        self::assertSame([ 'certificate' => null, 'privateKey' => false, 'matching' => null ], $this->store->status(self::PROFILE));

        $this->expectException(\InvalidArgumentException::class);
        $this->store->status('../../etc');
    }
}
