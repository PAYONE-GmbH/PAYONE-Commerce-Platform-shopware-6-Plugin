<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Controller;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use PayoneCommercePlatform\Shopware6\Integration\Serialization\ArrayData;
use PayoneCommercePlatform\Shopware6\Integration\Webhook\WebhookProcessor;
use PayoneCommercePlatform\Shopware6\ScheduledTask\CleanLogTaskHandler;
use PayoneCommercePlatform\Shopware6\Service\PluginConfigFactory;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The webhook events the shop received recently, for the administration. The events carry merchant IDs and event types only, but they belong to orders, so the log viewer may read them.
 */
#[Route(defaults: [ '_routeScope' => [ 'api' ] ])]
final class WebhookOverviewController extends AbstractController
{
    public const MAX_LIMIT = 100;

    private const ENVIRONMENTS = [ 'live', 'test' ];

    public function __construct(
        private readonly Connection $connection,
        private readonly PluginConfigFactory $config,
    ) {
    }

    #[Route(
        path: '/api/_action/payone-commerce-platform/webhooks',
        name: 'api.action.payone_commerce_platform.webhooks',
        methods: [ 'GET' ],
        defaults: [ '_acl' => [ 'payone_commerce_platform_log:read' ] ],
    )]
    public function list(Request $request): JsonResponse
    {
        $page         = max(1, $request->query->getInt('page', 1));
        $limit        = min(self::MAX_LIMIT, max(1, $request->query->getInt('limit', 25)));
        $environment  = $request->query->getString('environment');
        $environments = in_array($environment, self::ENVIRONMENTS, true) ? [ $environment ] : self::ENVIRONMENTS;

        $where     = 'environment IN (:environments)';
        $params    = [ 'environments' => $environments ];
        $types     = [ 'environments' => ArrayParameterType::STRING ];
        $profileId = $request->query->getString('profileId');

        // The tab of a payment profile shows the events of the profile's merchant.
        if ('' !== $profileId) {
            $merchantId = Uuid::isValid($profileId) ? $this->profileMerchantId($profileId) : null;

            if (null === $merchantId) {
                return new JsonResponse([ 'errors' => [ [ 'detail' => 'Unknown payment profile.' ] ] ], 404);
            }
            $params['merchant'] = $merchantId;
            $where              = $where . ' AND merchant_id = :merchant';
        }

        $total = (int) $this->connection->fetchOne(
            'SELECT COUNT(*) FROM payone_commerce_platform_webhook WHERE ' . $where,
            $params,
            $types,
        );
        $rows = $this->connection->fetchAllAssociative(
            sprintf(
                'SELECT event_id, type, merchant_id, environment, created_at FROM payone_commerce_platform_webhook WHERE %s ORDER BY created_at DESC, event_id ASC LIMIT %d OFFSET %d',
                $where,
                $limit,
                ($page - 1) * $limit,
            ),
            $params,
            $types,
        );
        /** @var mixed $lastRejection */
        $lastRejection = $this->connection->fetchOne(
            'SELECT MAX(created_at) FROM payone_commerce_platform_log WHERE type = :type AND message = :message',
            [ 'type' => 'webhook', 'message' => WebhookProcessor::REJECTION_MESSAGE ],
        );

        return new JsonResponse([
            'retentionDays' => CleanLogTaskHandler::WEBHOOK_RETENTION_DAYS,
            'lastRejection' => self::isoDate($lastRejection),
            'total'         => $total,
            'page'          => $page,
            'limit'         => $limit,
            'items'         => array_map(
                /** @param array<string, mixed> $row */
                static fn (array $row): array => [
                    'eventId'     => (string) $row['event_id'],
                    'type'        => (string) $row['type'],
                    'merchantId'  => (string) $row['merchant_id'],
                    'environment' => (string) $row['environment'],
                    'receivedAt'  => self::isoDate($row['created_at']),
                ],
                $rows,
            ),
        ]);
    }

    /** The merchant ID a profile uses: its own, or the one of the plugin configuration it inherits. */
    private function profileMerchantId(string $profileId): string|null
    {
        $profile = $this->connection->fetchAssociative(
            'SELECT merchant_id, sales_channel_id FROM payone_commerce_platform_payment_profile WHERE id = :id',
            [ 'id' => Uuid::fromHexToBytes($profileId) ],
        );

        if (false === $profile) {
            return null;
        }
        $merchantId = ArrayData::string($profile, 'merchant_id');
        $channel    = ArrayData::nullableString($profile, 'sales_channel_id');

        if ('inherit' !== $merchantId) {
            return $merchantId;
        }

        return $this->config->create(null === $channel ? null : Uuid::fromBytesToHex($channel))->getMerchantId();
    }

    /** The tables store UTC without a zone; the administration needs one to show local time. */
    private static function isoDate(mixed $value): string|null
    {
        if (!is_string($value) || '' === $value) {
            return null;
        }

        return (new \DateTimeImmutable($value, new \DateTimeZone('UTC')))->format(\DATE_RFC3339_EXTENDED);
    }
}
