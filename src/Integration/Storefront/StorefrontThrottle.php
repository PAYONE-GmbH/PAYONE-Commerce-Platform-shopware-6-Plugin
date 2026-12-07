<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Integration\Storefront;

use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\CacheStorage;

/**
 * Bounds the storefront endpoints that call PAYONE or Apple on every request. The session limit keeps a single
 * checkout from hammering, the client limit stops scripts that simply start a new guest session each time.
 * Like Shopware's own limiters it uses the rate limiter cache, so it only counts across requests where that
 * cache persists (not with the array cache of the dev environment).
 */
final readonly class StorefrontThrottle
{
    private const SESSION_INTERVAL = 2;

    /**
     * Only a backstop against scripts: behind a proxy without trusted proxy configuration all customers share one
     * IP, and a low limit would then block the payment form for everyone.
     */
    private const CLIENT_LIMIT = 600;

    private const CLIENT_INTERVAL = '5 minutes';

    public function __construct(
        private CacheItemPoolInterface $cache,
    ) {
    }

    /**
     * @return int|null seconds to wait, or null when the request may proceed
     */
    public function retryAfter(string $endpoint, Request $request, string $salesChannelId): int|null
    {
        $session = $request->getSession();
        $key     = 'pcp_throttle_' . $endpoint;
        $last    = (float) $session->get($key, 0);

        if (microtime(true) - $last < self::SESSION_INTERVAL) {
            return self::SESSION_INTERVAL;
        }
        $session->set($key, microtime(true));
        $ip = $request->getClientIp();

        if (null === $ip) {
            return null;
        }
        $limit = (new RateLimiterFactory(
            [
                'id'       => 'pcp_' . $endpoint,
                'policy'   => 'sliding_window',
                'limit'    => self::CLIENT_LIMIT,
                'interval' => self::CLIENT_INTERVAL,
            ],
            new CacheStorage($this->cache),
        ))->create($salesChannelId . '|' . $ip)->consume();

        return $limit->isAccepted() ? null : max(1, $limit->getRetryAfter()->getTimestamp() - time());
    }
}
