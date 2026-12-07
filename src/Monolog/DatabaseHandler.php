<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Monolog;

use Doctrine\DBAL\Connection;
use Monolog\Handler\AbstractProcessingHandler;
use Monolog\Level;
use Monolog\LogRecord;
use PayoneCommercePlatform\Shopware6\Integration\Security\SensitiveDataSanitizer;
use PayoneCommercePlatform\Shopware6\Integration\Serialization\JsonSerializer;
use PayoneCommercePlatform\Shopware6\Service\PluginConfigFactory;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

final class DatabaseHandler extends AbstractProcessingHandler
{
    private readonly string $processId;

    /**
     * @psalm-suppress ArgumentTypeCoercion
     */
    public function __construct(
        private readonly RequestStack $requestStack,
        private readonly Connection $connection,
        private readonly PluginConfigFactory $configFactory,
        private readonly JsonSerializer $json,
        private readonly SensitiveDataSanitizer $sanitizer,
        int|string|Level $level = Level::Debug,
        bool $bubble = true,
    ) {
        $this->processId = Uuid::randomHex();
        parent::__construct($level, $bubble);
    }

    #[\Override]
    protected function write(LogRecord $record): void
    {
        try {
            $this->persist($record);
        } catch (\Throwable $error) {
            try {
                $this->persistEmergency($record, $error);
            } catch (\Throwable) {
                // A failure to log must never break the code path that triggered the log call.
            }
        }
    }

    /**
     * @psalm-suppress InternalClass
     */
    private function persist(LogRecord $record): void
    {
        $context     = $this->sanitizer->sanitizeArray($record->context);
        $mainRequest = $this->requestStack->getMainRequest();
        /** @var ?string $salesChannelId */
        $salesChannelId = null;

        if ($mainRequest instanceof Request) {
            $salesChannelId = (string) $mainRequest->attributes->get('sw-sales-channel-id');

            if (!Uuid::isValid($salesChannelId)) {
                $salesChannelId = null;
            }
        }

        if (isset($context['sales_channel_id']) && is_string($context['sales_channel_id'])
            && Uuid::isValid($context['sales_channel_id'])) {
            $salesChannelId = $context['sales_channel_id'];
        }
        $pluginConfig = $this->configFactory->create($salesChannelId);

        if ($record->level->value < $pluginConfig->getMinimumLogLevel()) {
            return;
        }
        $paymentMethodId = null;

        if (isset($context['payment_method_id']) && is_string($context['payment_method_id'])
            && Uuid::isValid($context['payment_method_id'])) {
            $paymentMethodId = Uuid::fromHexToBytes($context['payment_method_id']);
        }
        $orderId        = null;
        $orderVersionId = null;

        if (isset($context['order_id']) && is_string($context['order_id'])
            && Uuid::isValid($context['order_id'])) {
            $orderId        = Uuid::fromHexToBytes($context['order_id']);
            $orderVersionId = Uuid::fromHexToBytes(
                isset($context['order_version_id']) && is_string($context['order_version_id'])
                    && Uuid::isValid($context['order_version_id']) ? $context['order_version_id'] : Defaults::LIVE_VERSION,
            );
        }
        $channel = $record->channel;

        if (isset($context['channel']) && is_string($context['channel'])) {
            $channel = $context['channel'];
        }
        $environment = null;

        if (isset($context['environment']) && is_string($context['environment'])) {
            $environment = $context['environment'];
        }
        $envelope = [
            'id'                => Uuid::randomBytes(),
            'message'           => mb_substr(
                $this->sanitizer->sanitizeString($record->message),
                0,
                255,
            ),
            'type'              => in_array(
                $context['type'] ?? '',
                [
                    'api_request',
                    'webhook',
                    'status_sync',
                    'aftersales',
                    'configuration',
                ],
                true,
            ) ? $context['type'] : 'general',
            'level'             => $record->level->value,
            'channel'           => $channel,
            'environment'       => $environment,
            'context'           => $this->json->encode($context),
            'extra'             => $this->json->encode($this->sanitizer->sanitizeArray($record->extra)),
            'payment_method_id' => $paymentMethodId,
            'order_id'          => $orderId,
            'order_version_id'  => $orderVersionId,
            'process_id'        => $this->processId,
            'updated_at'        => null,
            'created_at'        => (new \DateTime())->format(Defaults::STORAGE_DATE_TIME_FORMAT),
        ];

        try {
            $this->connection->insert('payone_commerce_platform_log', $envelope);
        } catch (\Throwable) {
            // FK targets can temporarily be unavailable while the surrounding transaction is
            // still being committed. Keep the useful JSON context, but retry without relations.
            $this->connection->insert(
                'payone_commerce_platform_log',
                [
                    'id'                => $envelope['id'],
                    'message'           => $envelope['message'],
                    'type'              => $envelope['type'],
                    'level'             => $envelope['level'],
                    'channel'           => $envelope['channel'],
                    'environment'       => $envelope['environment'],
                    'context'           => $envelope['context'],
                    'extra'             => $envelope['extra'],
                    'payment_method_id' => null,
                    'order_id'          => null,
                    'order_version_id'  => null,
                    'process_id'        => $envelope['process_id'],
                    'updated_at'        => null,
                    'created_at'        => $envelope['created_at'],
                ],
            );
        }
    }

    private function persistEmergency(LogRecord $record, \Throwable $error): void
    {
        $context = [
            'logging_error_class'   => $error::class,
            'logging_error_message' => $this->safeString($error->getMessage()),
        ];

        foreach ([
            'type',
            'operation',
            'correlation_id',
            'exception_class',
            'exception_message',
            'code',
            'status_code',
            'http_method',
            'uri',
            'order_id',
            'payment_method_id',
            'sales_channel_id',
            'environment',
        ] as $key) {
            if (!array_key_exists($key, $record->context)) {
                continue;
            }

            try {
                $context[$key] = $this->sanitizer->sanitize($record->context[$key]);
            } catch (\Throwable) {
                // Ignore the individual value; the emergency record itself is more important.
            }
        }

        try {
            $encodedContext = $this->json->encode($context);
        } catch (\Throwable) {
            $encodedContext = '{}';
        }

        $type = isset($record->context['type']) && is_string($record->context['type'])
            && in_array(
                $record->context['type'],
                [
                    'api_request',
                    'webhook',
                    'status_sync',
                    'aftersales',
                    'configuration',
                ],
                true,
            ) ? $record->context['type'] : 'general';
        $environment = isset($record->context['environment']) && is_string($record->context['environment'])
            ? $record->context['environment']
            : null;

        $this->connection->insert(
            'payone_commerce_platform_log',
            [
                'id'                => Uuid::randomBytes(),
                'message'           => $this->safeString($record->message),
                'type'              => $type,
                'level'             => $record->level->value,
                'channel'           => $record->channel,
                'environment'       => $environment,
                'context'           => $encodedContext,
                'extra'             => '{}',
                'payment_method_id' => null,
                'order_id'          => null,
                'order_version_id'  => null,
                'process_id'        => $this->processId,
                'updated_at'        => null,
                'created_at'        => (new \DateTime())->format(Defaults::STORAGE_DATE_TIME_FORMAT),
            ],
        );
    }

    private function safeString(string $value): string
    {
        try {
            return mb_substr($this->sanitizer->sanitizeString($value), 0, 255);
        } catch (\Throwable) {
            return 'PAYONE log persistence failed.';
        }
    }
}
