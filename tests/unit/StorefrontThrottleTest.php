<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Tests\Unit;

use PayoneCommercePlatform\Shopware6\Integration\Storefront\StorefrontThrottle;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

class StorefrontThrottleTest extends TestCase
{
    private const CHANNEL = '0123456789abcdef0123456789abcdef';

    public function testOneSessionMustWaitBetweenRequests(): void
    {
        $throttle = new StorefrontThrottle(new ArrayAdapter());
        $request  = $this->request('203.0.113.1');

        self::assertNull($throttle->retryAfter('token', $request, self::CHANNEL));
        self::assertSame(2, $throttle->retryAfter('token', $request, self::CHANNEL));
        // Endpoints are counted separately.
        self::assertNull($throttle->retryAfter('apple_merchant', $request, self::CHANNEL));
    }

    public function testNewGuestSessionsDoNotGetAroundTheClientLimit(): void
    {
        $throttle = new StorefrontThrottle(new ArrayAdapter());

        for ($i = 0; $i < 600; ++$i) {
            self::assertNull($throttle->retryAfter('token', $this->request('203.0.113.1'), self::CHANNEL));
        }

        self::assertGreaterThan(0, $throttle->retryAfter('token', $this->request('203.0.113.1'), self::CHANNEL));
        self::assertNull($throttle->retryAfter('token', $this->request('203.0.113.2'), self::CHANNEL));
    }

    private function request(string $ip): Request
    {
        $request = Request::create('https://shop.example/pcp/token', 'POST', server: [ 'REMOTE_ADDR' => $ip ]);
        $request->setSession(new Session(new MockArraySessionStorage()));

        return $request;
    }
}
