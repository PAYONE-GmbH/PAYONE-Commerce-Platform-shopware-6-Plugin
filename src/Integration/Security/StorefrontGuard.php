<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Integration\Security;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

final class StorefrontGuard
{
    public function token(
        Request $request,
        string $channel,
        string $method,
    ): string {
        $session = $request->getSession();
        $key     = 'pcp_csrf_' . $channel . '_' . $method;
        /** @var mixed $token */
        $token = $session->get($key);

        if (!is_string($token) || !preg_match('/^[a-f0-9]{64}\z/', $token)) {
            $token = bin2hex(random_bytes(32));
            $session->set($key, $token);
        }

        return $token;
    }

    public function verify(
        Request $request,
        string $channel,
        string $method,
        string|null $provided = null,
    ): void {
        $expected = $request->hasSession() ? $request->getSession()->get('pcp_csrf_' . $channel . '_' . $method) : null;
        $provided ??= $request->headers->get('x-pcp-csrf');

        if (!is_string($expected) || !is_string($provided) || !hash_equals($expected, $provided)) {
            throw new AccessDeniedHttpException('Invalid payment request.');
        }

        // Payment requests come from the shop's own pages. Same-site would also allow sibling subdomains, e.g. a
        // blog or another shop on the same registrable domain; browsers without the header are left to Origin.
        $site = $request->headers->get('sec-fetch-site');

        if (null !== $site && 'same-origin' !== $site) {
            throw new AccessDeniedHttpException('Cross-origin payment request.');
        }
        $origin = $request->headers->get('origin');

        if (null !== $origin && '' !== $origin && rtrim($origin, '/') !== $request->getSchemeAndHttpHost()) {
            throw new AccessDeniedHttpException('Invalid payment origin.');
        }
    }
}
