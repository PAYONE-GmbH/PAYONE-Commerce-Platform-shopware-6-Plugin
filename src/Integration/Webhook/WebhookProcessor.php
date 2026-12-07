<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Integration\Webhook;

use Doctrine\DBAL\Connection;
use PayoneCommercePlatform\Shopware6\Integration\Payment\PaymentOrchestrator;
use PayoneCommercePlatform\Shopware6\Integration\Persistence\TransactionStore;
use PayoneCommercePlatform\Shopware6\Integration\Security\SensitiveDataSanitizer;
use PayoneCommercePlatform\Shopware6\Integration\Security\WebhookKeyResolver;
use PayoneCommercePlatform\Shopware6\Integration\Security\WebhookSignature;
use PayoneCommercePlatform\Shopware6\Integration\Serialization\JsonSerializer;
use Psr\Log\LoggerInterface;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;

/**
 * @psalm-import-type TransactionRecord from TransactionStore
 * @psalm-import-type Candidate from WebhookKeyResolver
 */
final readonly class WebhookProcessor
{
    private const REJECTION_MESSAGE = 'PAYONE webhook signature rejected. Further rejections within 5 minutes are not logged.';

    public function __construct(
        private WebhookKeyResolver $keys,
        private WebhookSignature $signature,
        private TransactionStore $store,
        private Connection $connection,
        private PaymentOrchestrator $payments,
        private LoggerInterface $logger,
        private SensitiveDataSanitizer $sanitizer,
        private JsonSerializer $json,
    ) {
    }

    public function process(
        string $body,
        string $keyId,
        string $signature,
    ): void {
        if (strlen($body) > 1048576) {
            throw new \InvalidArgumentException('Webhook too large.', 413);
        }
        $verified = [];

        foreach ($this->keys->candidates($keyId) as $candidate) {
            if ($this->signature->verify(
                $body,
                $signature,
                $candidate['secret'],
            )) {
                $verified[] = $candidate;
            }
        }

        if ([] === $verified) {
            $this->logRejection(strlen($body));

            throw new \InvalidArgumentException('Invalid signature.', 401);
        }
        $event    = WebhookPayload::fromArray($this->json->decodeArray($body, 32));
        $matching = array_values(
            array_filter(
                $verified,
                /** @param Candidate $key */
                static fn (array $key): bool => $key['merchant'] === $event['merchantId'],
            ),
        );

        if (count(array_unique(array_column($matching, 'environment'))) > 1) {
            throw new \InvalidArgumentException('Webhook key must identify one environment.', 401);
        }
        $candidate = $matching[0] ?? null;

        if (null === $candidate) {
            throw new \InvalidArgumentException('Webhook merchant mismatch.', 401);
        }

        if (!preg_match(
            '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:\d{2})\z/',
            $event['created'],
        )) {
            throw new \InvalidArgumentException('Invalid webhook timestamp.', 400);
        }

        try {
            $created = new \DateTimeImmutable($event['created']);
        } catch (\Exception) {
            throw new \InvalidArgumentException('Invalid webhook timestamp.', 400);
        }
        $created     = $created->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s.v');
        $identifiers = [
            $event['checkout']['id'] ?? null,
            $event['commerceCase']['id'] ?? null,
            $event['paymentExecution']['id'] ?? null,
            $event['payment']['id'] ?? $event['paymentExecution']['paymentId'] ?? null,
            $event['commerceCase']['merchantReference']
                ?? $event['checkout']['merchantReference']
                ?? $event['checkout']['references']['merchantReference']
                ?? $event['payment']['paymentOutput']['references']['merchantReference']
                ?? $event['paymentExecution']['merchantReference']
                ?? $event['refund']['refundOutput']['references']['merchantReference'] ?? null,
        ];
        $record = $this->store->findRemote(
            $event['merchantId'],
            $candidate['environment'],
            ...$identifiers,
        );

        if (null === $record) {
            // A webhook can beat the create response. Retrying lets the committed remote identifiers catch up.
            if ($this->store->hasUnmappedCreation($event['merchantId'], $candidate['environment'])) {
                throw new \RuntimeException('Transaction mapping is not ready.', 503);
            }
            $this->logger->info(
                'PAYONE webhook for an unrelated checkout ignored.',
                [
                    'type'        => 'webhook',
                    'event_id'    => $event['id'],
                    'environment' => $candidate['environment'],
                ],
            );

            return;
        }
        $hash     = hash('sha256', $body);
        $recorded = $this->store->locked(
            $record['order_transaction_id'],
            /** @param TransactionRecord $record */
            function (array $record) use ($event, $candidate, $hash, $created): bool {
                $existing = $this->connection->fetchOne(
                    'SELECT body_hash FROM payone_commerce_platform_webhook WHERE event_id = :id AND merchant_id = :merchant AND environment = :env',
                    [
                        'id'       => $event['id'],
                        'merchant' => $event['merchantId'],
                        'env'      => $candidate['environment'],
                    ],
                );

                if (false !== $existing) {
                    if (!is_string($existing)) {
                        throw new \UnexpectedValueException('Invalid stored webhook hash.');
                    }

                    if (!hash_equals($existing, $hash)) {
                        throw new \InvalidArgumentException('Webhook identifier reused with a different payload.', 409);
                    }

                    return false;
                }

                if (isset($event['checkout']['id']) && null !== $record['checkout_id']
                    && $event['checkout']['id'] !== $record['checkout_id']) {
                    throw new \InvalidArgumentException('Webhook checkout mismatch.', 400);
                }

                if (isset($event['commerceCase']['id']) && null !== $record['commerce_case_id']
                    && $event['commerceCase']['id'] !== $record['commerce_case_id']) {
                    throw new \InvalidArgumentException('Webhook commerce case mismatch.', 400);
                }

                if (isset($event['payment']['id']) && null !== $record['payment_id']
                    && $event['payment']['id'] !== $record['payment_id']) {
                    throw new \InvalidArgumentException('Webhook payment mismatch.', 400);
                }
                $this->connection->transactional(
                    function () use ($record, $event, $candidate, $hash, $created): void {
                        // Older than the last webhook or the last GET means outdated, e.g. redelivered after a 503.
                        // Such an event must not roll the state back; a GET checks whether it still says anything new.
                        $known = max($record['last_webhook_at'] ?? '', $record['snapshot']['syncedAt'] ?? '');
                        $fresh = $created >= $known;

                        if ($fresh) {
                            // The webhook only triggers the GET below. Whoever can read the API secret (e.g. via
                            // system_config:read) can sign webhooks, so the financial state comes from PAYONE only.
                            $snapshot                 = $record['snapshot'];
                            $snapshot['needsRefresh'] = true;

                            $this->store->update(
                                $record['order_transaction_id'],
                                [
                                    'snapshot'         => $snapshot,
                                    'last_webhook_at'  => $created,
                                    'checkout_id'      => $record['checkout_id'] ?? $event['checkout']['id'] ?? null,
                                    'commerce_case_id' => $record['commerce_case_id'] ?? $event['commerceCase']['id'] ?? null,
                                    'payment_id'       => $record['payment_id'] ?? $event['payment']['id'] ?? $event['paymentExecution']['paymentId'] ?? null,
                                    'next_sync_at'     => TransactionStore::now(),
                                ],
                            );
                        } else {
                            $this->store->update(
                                $record['order_transaction_id'],
                                [ 'next_sync_at' => TransactionStore::now() ],
                            );
                        }
                        $this->connection->insert(
                            'payone_commerce_platform_webhook',
                            [
                                'event_id'    => $event['id'],
                                'merchant_id' => $event['merchantId'],
                                'environment' => $candidate['environment'],
                                'type'        => $event['type'],
                                'body_hash'   => $hash,
                                'created_at'  => TransactionStore::now(),
                            ],
                        );
                    },
                );
                $this->logger->info(
                    'PAYONE webhook processed.',
                    [
                        'type'              => 'webhook',
                        'order_id'          => $record['order_id'],
                        'payment_method_id' => $record['payment_method_id'],
                        'environment'       => $candidate['environment'],
                        'event'             => $this->sanitizer->sanitize($event),
                    ],
                );

                return true;
            },
        );

        if (!$recorded) {
            return;
        }

        try {
            // Asked right away, so a payment completed without the customer returning is known within the
            // request. The lock is taken again: the GET may take seconds and must not hold the webhook's work.
            $this->payments->refresh($record['order_transaction_id'], Context::createCLIContext());
        } catch (\Throwable) {
            // The event is stored and the sync task repeats the GET (next_sync_at is now); the failed call
            // itself is in the API log. PAYONE must not redeliver because its API did not answer.
        }
    }

    /**
     * The endpoint is public: logging every rejected request would let anyone fill the log table. One entry per
     * five minutes is enough to notice a misconfigured key or secret. The log table itself is the marker, so this
     * works without a shared cache; the lookup uses the (type, created_at) index and is cheaper than the insert.
     */
    private function logRejection(int $bodyBytes): void
    {
        $since  = (new \DateTime('-5 minutes'))->format(Defaults::STORAGE_DATE_TIME_FORMAT);
        $logged = $this->connection->fetchOne(
            'SELECT 1 FROM payone_commerce_platform_log WHERE type = :type AND created_at >= :since AND message = :message LIMIT 1',
            [ 'type' => 'webhook', 'since' => $since, 'message' => self::REJECTION_MESSAGE ],
        );

        if (false !== $logged) {
            return;
        }
        $this->logger->warning(self::REJECTION_MESSAGE, [ 'type' => 'webhook', 'body_bytes' => $bodyBytes ]);
    }
}
