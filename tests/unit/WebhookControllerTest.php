<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Tests\Unit;

use PayoneCommercePlatform\Shopware6\Controller\WebhookController;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Attribute\Route;

class WebhookControllerTest extends TestCase
{
    public function testWebhookRouteDoesNotRequireAdminApiAuthentication(): void
    {
        $route = (new \ReflectionClass(WebhookController::class))->getAttributes(Route::class)[0]->newInstance();

        // Shopware's ApiAuthenticationListener reads exactly this key; PAYONE only signs the body.
        self::assertFalse($route->defaults['auth_required'] ?? true);
    }
}
