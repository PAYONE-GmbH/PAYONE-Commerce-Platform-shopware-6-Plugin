<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Tests\Unit;

/**
 * Self-signed stand-ins for Apple's merchant identity certificate, with the merchant ID where Apple puts it.
 */
final class ApplePayCertificateFactory
{
    /** @return array{string, string} PEM certificate and PEM private key */
    public static function pair(string $passphrase = '', int $days = 365): array
    {
        $key = openssl_pkey_new([ 'private_key_bits' => 2048, 'private_key_type' => \OPENSSL_KEYTYPE_RSA ]);
        $csr = false === $key ? false : openssl_csr_new(
            [ 'UID' => 'merchant.de.example.shop', 'CN' => 'Merchant ID: merchant.de.example.shop' ],
            $key,
            [ 'digest_alg' => 'sha256' ],
        );
        $certificate = false === $csr ? false : openssl_csr_sign($csr, null, $key, $days, [ 'digest_alg' => 'sha256' ]);

        if (false === $key || false === $certificate
            || !openssl_x509_export($certificate, $certificatePem)
            || !openssl_pkey_export($key, $keyPem, '' === $passphrase ? null : $passphrase)) {
            throw new \RuntimeException('Could not create a test certificate.');
        }

        return [ $certificatePem, $keyPem ];
    }

    public static function der(string $pem): string
    {
        return (string) base64_decode(self::body($pem), true);
    }

    public static function body(string $pem): string
    {
        return (string) preg_replace('/-----[^-]+-----|\s/', '', $pem);
    }
}
