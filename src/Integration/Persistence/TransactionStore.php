<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Integration\Persistence;

use Doctrine\DBAL\Connection;
use PayoneCommercePlatform\Shopware6\Integration\Payment\CheckoutSnapshot;
use PayoneCommercePlatform\Shopware6\Integration\Payment\MerchantReference;
use PayoneCommercePlatform\Shopware6\Integration\Serialization\ArrayData;
use PayoneCommercePlatform\Shopware6\Integration\Serialization\JsonSerializer;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * @psalm-import-type Snapshot from CheckoutSnapshot
 * @psalm-type OriginalPayment = array{order_id: string, sales_channel_id: string, payment_method_id: string, merchant_id: string, environment: string, technical_name: string, amount: int, currency: string}
 * @psalm-type TransactionRecord = array{
 *     order_transaction_id: string, order_transaction_version_id: string, order_id: string,
 *     sales_channel_id: string, payment_method_id: string, merchant_id: string, merchant_reference: string,
 *     environment: string, technical_name: string, amount: int, currency: string, state: string,
 *     commerce_case_id: string|null, checkout_id: string|null, payment_execution_id: string|null,
 *     payment_id: string|null, snapshot: Snapshot, redirect_url: string|null, last_webhook_at: string|null,
 *     next_sync_at: string|null, sync_attempts: int, payment_flow: string, created_at: string, updated_at: string
 * }
 * @psalm-type TransactionUpdate = array{
 *     commerce_case_id?: string|null, checkout_id?: string|null, payment_execution_id?: string|null,
 *     payment_id?: string|null, state?: string, snapshot?: Snapshot, redirect_url?: string|null,
 *     last_webhook_at?: string|null, next_sync_at?: string|null, sync_attempts?: int, payment_flow?: string
 * }
 */
final readonly class TransactionStore
{
    public function __construct(
        private Connection $connection,
        private JsonSerializer $json,
        private OperationStore $operations,
    ) {
    }

    /**
     * Creates the transaction row on the first call. $referenceBase is the merchant reference of the first attempt,
     * see {@see MerchantReference::base()}. If another transaction already uses it (e.g. a second transaction of
     * the same order), the next free -2, -3 … is taken.
     *
     * @param OriginalPayment $data
     * @return TransactionRecord
     */
    public function ensure(string $transactionId, array $data, string|null $referenceBase = null): array
    {
        $base = $referenceBase ?? 'sw-' . $transactionId;

        for ($try = 0; $try < 5 && null === $this->get($transactionId); ++$try) {
            $this->insert($transactionId, $data, $this->freeReference($base, 1));
        }
        $record = $this->get($transactionId)
            ?? throw new \RuntimeException('Payment transaction could not be persisted.');

        foreach ([
            'order_id',
            'sales_channel_id',
            'payment_method_id',
            'merchant_id',
            'environment',
            'technical_name',
            'currency',
            'amount',
        ] as $field) {
            if ((string) $record[$field] !== (string) $data[$field]) {
                throw new \RuntimeException('The original PAYONE payment must not be changed.');
            }
        }

        return $record;
    }

    /** @param OriginalPayment $data */
    private function insert(string $transactionId, array $data, string $reference): void
    {
        $now = self::now();
        $this->connection->executeStatement(
            'INSERT IGNORE INTO payone_commerce_platform_transaction
            (order_transaction_id, order_transaction_version_id, order_id, sales_channel_id, payment_method_id,
             merchant_id, merchant_reference, environment, technical_name, amount, currency, created_at, updated_at)
             VALUES (:transaction, :version, :order, :channel, :method, :merchant, :reference, :environment, :technical, :amount, :currency, :now, :now)',
            [
                'transaction' => Uuid::fromHexToBytes($transactionId),
                'version'     => Uuid::fromHexToBytes(Defaults::LIVE_VERSION),
                'order'       => Uuid::fromHexToBytes($data['order_id']),
                'channel'     => Uuid::fromHexToBytes($data['sales_channel_id']),
                'method'      => Uuid::fromHexToBytes($data['payment_method_id']),
                'merchant'    => $data['merchant_id'],
                'reference'   => $reference,
                'environment' => $data['environment'],
                'technical'   => $data['technical_name'],
                'amount'      => $data['amount'],
                'currency'    => $data['currency'],
                'now'         => $now,
            ],
        );
    }

    /** First reference of $base from attempt $from on that no transaction row uses. */
    private function freeReference(string $base, int $from): string
    {
        for ($attempt = max(1, $from); ; ++$attempt) {
            $reference = MerchantReference::attempt($base, $attempt);

            if (strlen(MerchantReference::mandate($reference)) > MerchantReference::MAX_MANDATE) {
                throw new \RuntimeException('Too many PAYONE attempts for this transaction.');
            }

            if (false === $this->connection->fetchOne(
                'SELECT 1 FROM payone_commerce_platform_transaction WHERE merchant_reference = :reference',
                [ 'reference' => $reference ],
            )) {
                return $reference;
            }
        }
    }

    /** @return TransactionRecord|null */
    public function get(string $id): array|null
    {
        $row = $this->connection->fetchAssociative(
            'SELECT * FROM payone_commerce_platform_transaction WHERE order_transaction_id = :id',
            [ 'id' => Uuid::fromHexToBytes($id) ],
        );

        return false === $row ? null : $this->decode($row);
    }

    /** @return TransactionRecord|null */
    public function findRemote(
        string $merchant,
        string $environment,
        string|null $checkout,
        string|null $case,
        string|null $payment,
        string|null $gatewayPayment = null,
        string|null $reference = null,
    ): array|null {
        foreach ([
            'checkout_id'          => $checkout,
            'payment_execution_id' => $payment,
            'payment_id'           => $gatewayPayment,
            'commerce_case_id'     => $case,
        ] as $column => $value) {
            if (null === $value || '' === $value) {
                continue;
            }
            $row = $this->connection->fetchAssociative(
                "SELECT * FROM payone_commerce_platform_transaction WHERE merchant_id = :merchant AND environment = :environment AND {$column} = :value LIMIT 1",
                [
                    'merchant'    => $merchant,
                    'environment' => $environment,
                    'value'       => $value,
                ],
            );

            if (false !== $row) {
                return $this->decode($row);
            }
        }

        if (null !== $reference && '' !== $reference) {
            if (preg_match('/^[a-f0-9]{20}\z/', $reference) || preg_match('/^sw-[a-f0-9]{32}\z/', $reference)) {
                $pattern = str_starts_with($reference, 'sw-') ? $reference : 'sw-' . $reference . '%';
                $sql     = 'SELECT * FROM payone_commerce_platform_transaction WHERE merchant_reference LIKE :reference AND merchant_id = :merchant AND environment = :environment LIMIT 2';
            } else {
                // Order number references ({@see MerchantReference}) only match exactly.
                $pattern = $reference;
                $sql     = 'SELECT * FROM payone_commerce_platform_transaction WHERE merchant_reference = :reference AND merchant_id = :merchant AND environment = :environment LIMIT 2';
            }
            $rows = $this->connection->fetchAllAssociative(
                $sql,
                [
                    'reference'   => $pattern,
                    'merchant'    => $merchant,
                    'environment' => $environment,
                ],
            );

            if (1 === count($rows)) {
                return $this->decode($rows[0]);
            }
        }

        return null;
    }

    public function hasUnmappedCreation(string $merchant, string $environment): bool
    {
        return (bool) $this->connection->fetchOne(
            "SELECT 1 FROM payone_commerce_platform_transaction WHERE merchant_id = :merchant AND environment = :environment AND checkout_id IS NULL AND state IN ('creating', 'unknown') LIMIT 1",
            [ 'merchant' => $merchant, 'environment' => $environment ],
        );
    }

    /** @return list<TransactionRecord> */
    public function forOrder(string $orderId): array
    {
        return array_map(
            $this->decode(...),
            $this->connection->fetchAllAssociative(
                'SELECT * FROM payone_commerce_platform_transaction WHERE order_id = :id ORDER BY created_at DESC',
                [ 'id' => Uuid::fromHexToBytes($orderId) ],
            ),
        );
    }

    public function hasPendingOperation(string $transactionId): bool
    {
        return $this->operations->hasPending($transactionId);
    }

    /** @param TransactionRecord $record */
    public function assertCanStart(array $record): void
    {
        if (false !== $this->connection->fetchOne(
            'SELECT 1 FROM payone_commerce_platform_transaction WHERE active_order_id = :order AND order_transaction_id <> :transaction LIMIT 1',
            [
                'order'       => Uuid::fromHexToBytes($record['order_id']),
                'transaction' => Uuid::fromHexToBytes($record['order_transaction_id']),
            ],
        )) {
            throw new \RuntimeException(
                'The earlier PAYONE payment must be resolved before changing payment method.',
                409,
            );
        }
    }

    /** @param TransactionUpdate $values */
    public function update(string $id, array $values): void
    {
        $allowed = [
            'commerce_case_id',
            'checkout_id',
            'payment_execution_id',
            'payment_id',
            'state',
            'snapshot',
            'redirect_url',
            'last_webhook_at',
            'next_sync_at',
            'sync_attempts',
            'payment_flow',
        ];

        if (array_diff(array_keys($values), $allowed)) {
            throw new \InvalidArgumentException('Invalid transaction field.');
        }

        if (isset($values['snapshot'])) {
            $values['snapshot'] = $this->json->encode($values['snapshot']);
        }
        $values['updated_at'] = self::now();
        $this->connection->update(
            'payone_commerce_platform_transaction',
            $values,
            [ 'order_transaction_id' => Uuid::fromHexToBytes($id) ],
        );
    }

    /**
     * Prepares a failed transaction for a new PAYONE attempt. Shopware reopens the same order transaction when
     * the customer retries with the same payment method, but every attempt needs its own commerce case, whose
     * merchant reference must be unique: <base>, then <base>-2, <base>-3 … where <base> is sw-<transaction id>
     * or the prefixed order number ({@see MerchantReference}). The reference also yields the SEPA mandate
     * reference, which is limited to 35 characters.
     *
     * The new attempt runs in $environment, the currently configured one, not in the environment of the old attempt.
     *
     * @return TransactionRecord
     */
    public function restart(string $id, string $environment, string|null $referenceBase = null): array
    {
        $record  = $this->require($id);
        $base    = $referenceBase ?? 'sw-' . $id;
        $current = MerchantReference::attemptOf($record['merchant_reference'], $base);
        $next    = $this->freeReference($base, $current + 1);
        $this->connection->update(
            'payone_commerce_platform_transaction',
            [
                'merchant_reference'   => $next,
                'environment'          => $environment,
                'state'                => 'new',
                'commerce_case_id'     => null,
                'checkout_id'          => null,
                'payment_execution_id' => null,
                'payment_id'           => null,
                'snapshot'             => null,
                'redirect_url'         => null,
                'return_token'         => null,
                'return_url'           => null,
                'return_pending_until' => null,
                'last_webhook_at'      => null,
                'next_sync_at'         => null,
                'sync_attempts'        => 0,
                'updated_at'           => self::now(),
            ],
            [ 'order_transaction_id' => Uuid::fromHexToBytes($id) ],
        );

        return $this->require($id);
    }

    /**
     * Stores Shopware's return URL behind a random token, because PAYONE limits return URLs to 200 characters
     * and Shopware's finalize URL carries a signed JWT.
     *
     * Also opens the window in which the customer can still return through Shopware's payment flow,
     * see {@see self::awaitsCustomerReturn()}.
     */
    public function issueReturnToken(string $id, string $returnUrl, int $windowSeconds): string
    {
        $token = bin2hex(random_bytes(16));
        $this->connection->executeStatement(
            'UPDATE payone_commerce_platform_transaction
             SET return_url = :url, return_token = :token,
                 return_pending_until = DATE_ADD(UTC_TIMESTAMP(3), INTERVAL :window SECOND), updated_at = :now
             WHERE order_transaction_id = :id',
            [
                'url'    => $returnUrl,
                'token'  => $token,
                'window' => max(0, $windowSeconds),
                'now'    => self::now(),
                'id'     => Uuid::fromHexToBytes($id),
            ],
        );

        return $token;
    }

    /**
     * True while Shopware can still pay()/finalize() this transaction. Shopware then sets the failed/cancelled
     * state itself, so the plugin must not do so first.
     */
    public function awaitsCustomerReturn(string $id): bool
    {
        return null !== $this->returnWindowEnd($id);
    }

    /** End of the still open customer return window (UTC), see {@see self::awaitsCustomerReturn()}. */
    public function returnWindowEnd(string $id): string|null
    {
        /** @var mixed $end */
        $end = $this->connection->fetchOne(
            'SELECT return_pending_until FROM payone_commerce_platform_transaction WHERE order_transaction_id = :id AND return_pending_until > UTC_TIMESTAMP(3)',
            [ 'id' => Uuid::fromHexToBytes($id) ],
        );

        return is_string($end) ? $end : null;
    }

    /**
     * Ends the window opened by {@see self::issueReturnToken()} once Shopware has finalized the transaction
     * without changing its state, so that sync applies a rejection PAYONE only reports afterwards.
     */
    public function closeReturnWindow(string $id): void
    {
        $this->connection->executeStatement(
            // The return link only stands in for Shopware's finalize URL, which is used up by now.
            'UPDATE payone_commerce_platform_transaction SET return_pending_until = NULL, return_token = NULL, return_url = NULL, updated_at = :now WHERE order_transaction_id = :id',
            [
                'now' => self::now(),
                'id'  => Uuid::fromHexToBytes($id),
            ],
        );
    }

    /**
     * The token is valid as long as Shopware's payment token behind it, i.e. while the return window is open.
     */
    public function returnUrl(string $token): string|null
    {
        /** @var mixed $url */
        $url = $this->connection->fetchOne(
            'SELECT return_url FROM payone_commerce_platform_transaction WHERE return_token = :token AND return_pending_until > UTC_TIMESTAMP(3)',
            [ 'token' => $token ],
        );

        return is_string($url) ? $url : null;
    }

    /**
     * The transaction behind a return token, as long as its return window is open (see {@see self::returnUrl()}).
     *
     * @return TransactionRecord|null
     */
    public function findByReturnToken(string $token): array|null
    {
        $row = $this->connection->fetchAssociative(
            'SELECT * FROM payone_commerce_platform_transaction WHERE return_token = :token AND return_pending_until > UTC_TIMESTAMP(3)',
            [ 'token' => $token ],
        );

        return false === $row ? null : $this->decode($row);
    }

    /**
     * @template TResult
     * @param callable(TransactionRecord): TResult $callback
     * @return TResult
     */
    public function locked(string $id, callable $callback): mixed
    {
        $owner   = bin2hex(random_bytes(16));
        $claimed = $this->connection->executeStatement(
            'UPDATE payone_commerce_platform_transaction SET lock_owner = :owner, locked_until = DATE_ADD(UTC_TIMESTAMP(3), INTERVAL 120 SECOND) WHERE order_transaction_id = :id AND (lock_owner IS NULL OR locked_until < UTC_TIMESTAMP(3))',
            [ 'owner' => $owner, 'id' => Uuid::fromHexToBytes($id) ],
        );

        if (1 !== $claimed) {
            throw new TransactionLockedException();
        }

        try {
            return $callback($this->require($id));
        } finally {
            $this->connection->executeStatement(
                'UPDATE payone_commerce_platform_transaction SET lock_owner = NULL, locked_until = NULL WHERE order_transaction_id = :id AND lock_owner = :owner',
                [ 'id' => Uuid::fromHexToBytes($id), 'owner' => $owner ],
            );
        }
    }

    /** @return list<TransactionRecord> */
    public function due(int $limit = 50): array
    {
        return array_map(
            $this->decode(...),
            $this->connection->fetchAllAssociative(
                'SELECT * FROM payone_commerce_platform_transaction WHERE next_sync_at <= UTC_TIMESTAMP(3) AND (locked_until IS NULL OR locked_until < UTC_TIMESTAMP(3)) ORDER BY next_sync_at LIMIT ' . max(1, min(100, $limit)),
            ),
        );
    }

    /**
     * Postpones the next sync after a failed one, unless something else (e.g. a webhook) rescheduled it meanwhile.
     */
    public function deferSync(string $id, string|null $scheduledAt, int $attempts, string|null $nextSyncAt): void
    {
        $this->connection->executeStatement(
            'UPDATE payone_commerce_platform_transaction SET sync_attempts = :attempts, next_sync_at = :next, updated_at = :now
             WHERE order_transaction_id = :id AND next_sync_at <=> :scheduled',
            [
                'attempts'  => $attempts,
                'next'      => $nextSyncAt,
                'now'       => self::now(),
                'id'        => Uuid::fromHexToBytes($id),
                'scheduled' => $scheduledAt,
            ],
        );
    }

    public static function now(): string
    {
        return (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format(Defaults::STORAGE_DATE_TIME_FORMAT);
    }

    /** @return TransactionRecord */
    public function require(string $id): array
    {
        return $this->get($id) ?? throw new \RuntimeException('Unknown PAYONE transaction.');
    }

    /**
     * @param array<string, mixed> $row
     * @return TransactionRecord
     */
    private function decode(array $row): array
    {
        $snapshot = ArrayData::nullableString($row, 'snapshot');

        return [
            'order_transaction_id'         => Uuid::fromBytesToHex(ArrayData::string($row, 'order_transaction_id')),
            'order_transaction_version_id' => Uuid::fromBytesToHex(ArrayData::string($row, 'order_transaction_version_id')),
            'order_id'                     => Uuid::fromBytesToHex(ArrayData::string($row, 'order_id')),
            'sales_channel_id'             => Uuid::fromBytesToHex(ArrayData::string($row, 'sales_channel_id')),
            'payment_method_id'            => Uuid::fromBytesToHex(ArrayData::string($row, 'payment_method_id')),
            'merchant_id'                  => ArrayData::string($row, 'merchant_id'),
            'merchant_reference'           => ArrayData::string($row, 'merchant_reference'),
            'environment'                  => ArrayData::string($row, 'environment'),
            'technical_name'               => ArrayData::string($row, 'technical_name'),
            'amount'                       => ArrayData::databaseInteger($row, 'amount'),
            'currency'                     => ArrayData::string($row, 'currency'),
            'state'                        => ArrayData::string($row, 'state'),
            'commerce_case_id'             => ArrayData::nullableString($row, 'commerce_case_id'),
            'checkout_id'                  => ArrayData::nullableString($row, 'checkout_id'),
            'payment_execution_id'         => ArrayData::nullableString($row, 'payment_execution_id'),
            'payment_id'                   => ArrayData::nullableString($row, 'payment_id'),
            'snapshot'                     => null === $snapshot || '' === $snapshot ? [] : CheckoutSnapshot::fromArray($this->json->decodeArray($snapshot, 64)),
            'redirect_url'                 => ArrayData::nullableString($row, 'redirect_url'),
            'last_webhook_at'              => ArrayData::nullableString($row, 'last_webhook_at'),
            'next_sync_at'                 => ArrayData::nullableString($row, 'next_sync_at'),
            'sync_attempts'                => ArrayData::databaseInteger($row, 'sync_attempts'),
            'payment_flow'                 => ArrayData::string($row, 'payment_flow'),
            'created_at'                   => ArrayData::string($row, 'created_at'),
            'updated_at'                   => ArrayData::string($row, 'updated_at'),
        ];
    }
}
