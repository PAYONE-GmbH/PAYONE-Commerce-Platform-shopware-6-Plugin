<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Integration\Security;

final class WebhookSignature
{
    public function verify(
        string $body,
        string $signature,
        string $secret,
    ): bool {
        $decoded = base64_decode($signature, true);

        return '' !== $secret && false !== $decoded && 32 === \strlen($decoded)
            && hash_equals(
                hash_hmac(
                    'sha256',
                    $body,
                    $secret,
                    true,
                ),
                $decoded,
            );
    }
}
