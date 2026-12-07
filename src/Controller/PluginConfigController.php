<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Controller;

use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The plugin settings the payment profile pages show as inherited values.
 *
 * Shopware's own system config API would hand out every setting of the shop, including the API secrets, to
 * anybody who may read system config. This route only returns the plugin's settings and never the secrets.
 */
#[Route(defaults: [ '_routeScope' => [ 'api' ] ])]
final class PluginConfigController extends AbstractController
{
    public const DOMAIN = 'PayoneCommercePlatform.config';

    private const SECRETS = [ 'apiSecret', 'testApiSecret' ];

    public function __construct(
        private readonly SystemConfigService $systemConfig,
    ) {
    }

    #[Route(
        path: '/api/_action/payone-commerce-platform/config',
        name: 'api.action.payone_commerce_platform.config',
        methods: [ 'GET' ],
        defaults: [ '_acl' => [ 'payone_commerce_platform_payment_profile:read' ] ],
    )]
    public function config(Request $request): JsonResponse
    {
        $salesChannelId = $request->query->getString('salesChannelId');
        // The same call Shopware's own system config route makes; it is marked internal for plugins.
        /** @psalm-suppress InternalMethod */
        $values = $this->systemConfig->getDomain(self::DOMAIN, '' === $salesChannelId ? null : $salesChannelId, true);

        foreach (self::SECRETS as $secret) {
            $key = self::DOMAIN . '.' . $secret;

            if (array_key_exists($key, $values)) {
                // The pages only need to know whether a secret is set, not what it is.
                $values[$key] = is_string($values[$key]) && '' !== $values[$key] ? '••••••••' : '';
            }
        }

        return new JsonResponse((object) $values);
    }
}
