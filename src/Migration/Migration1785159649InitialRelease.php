<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Migration;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * @internal
 */
final class Migration1785159649InitialRelease extends MigrationStep
{
    #[\Override]
    public function getCreationTimestamp(): int
    {
        return 1785159649;
    }

    /**
     * @throws Exception
     */
    #[\Override]
    public function update(Connection $connection): void
    {
        $this->createLogTable($connection);
        $this->createPaymentProfileTable($connection);
        $this->createTransactionTable($connection);
        $this->createWebhookTable($connection);
        $this->createOperationTable($connection);
        $this->createAftersalesQueueTable($connection);
    }

    #[\Override]
    public function updateDestructive(Connection $connection): void
    {
    }

    private function createLogTable(Connection $connection): void
    {
        $connection->executeStatement(
            <<<'SQL'
            CREATE TABLE IF NOT EXISTS `payone_commerce_platform_log` (
                `id` BINARY(16) NOT NULL,
                `message` VARCHAR(255) NOT NULL,
                `level` INT(11) NOT NULL,
                `channel` VARCHAR(255) NOT NULL,
                `type` VARCHAR(32) NOT NULL DEFAULT 'general',
                `environment` VARCHAR(16) NULL,
                `context` JSON NULL,
                `extra` JSON NULL,
                `payment_method_id` BINARY(16) NULL,
                `order_id` BINARY(16) NULL,
                `order_version_id` BINARY(16) NULL,
                `process_id` VARCHAR(32) NULL,
                `created_at` DATETIME(3) NOT NULL,
                `updated_at` DATETIME(3) NULL,
                PRIMARY KEY (`id`),
                CONSTRAINT `json.payone_commerce_platform_log.context` CHECK (JSON_VALID(`context`)),
                CONSTRAINT `json.payone_commerce_platform_log.extra` CHECK (JSON_VALID(`extra`)),
                KEY `fk.payone_commerce_platform_log.payment_method_id` (`payment_method_id`),
                KEY `fk.payone_commerce_platform_log.order_id` (`order_id`, `order_version_id`),
                KEY `idx.pcp.log.type` (`type`, `created_at`),
                KEY `idx.pcp.log.created` (`created_at`),
                CONSTRAINT `fk.payone_commerce_platform_log.payment_method_id` FOREIGN KEY (`payment_method_id`)
                    REFERENCES `payment_method` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
                CONSTRAINT `fk.payone_commerce_platform_log.order_id` FOREIGN KEY (`order_id`, `order_version_id`)
                    REFERENCES `order` (`id`, `version_id`) ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL,
        );
    }

    private function createPaymentProfileTable(Connection $connection): void
    {
        $connection->executeStatement(
            <<<'SQL'
            CREATE TABLE IF NOT EXISTS `payone_commerce_platform_payment_profile` (
                `id` BINARY(16) NOT NULL,
                `payment_method_id` BINARY(16) NOT NULL,
                `sales_channel_id` BINARY(16) NULL,
                `scope_id` BINARY(16) GENERATED ALWAYS AS (
                    COALESCE(`sales_channel_id`, UNHEX('00000000000000000000000000000000'))
                ) VIRTUAL,
                `technical_name` VARCHAR(255) NOT NULL,
                `active` TINYINT(1) NOT NULL DEFAULT 1,
                `authorization_method` VARCHAR(32) NOT NULL DEFAULT 'inherit',
                `provide_narrative_text` TINYINT(1) NULL,
                `merchant_id` VARCHAR(255) NOT NULL DEFAULT 'inherit',
                `api_key` VARCHAR(255) NOT NULL DEFAULT 'inherit',
                `api_secret` VARCHAR(255) NOT NULL DEFAULT 'inherit',
                `test_api_key` VARCHAR(255) NOT NULL DEFAULT 'inherit',
                `test_api_secret` VARCHAR(255) NOT NULL DEFAULT 'inherit',
                `status_appointed` VARCHAR(255) NOT NULL DEFAULT 'inherit',
                `status_capture` VARCHAR(255) NOT NULL DEFAULT 'inherit',
                `status_partial_capture` VARCHAR(255) NOT NULL DEFAULT 'inherit',
                `status_paid` VARCHAR(255) NOT NULL DEFAULT 'inherit',
                `status_underpaid` VARCHAR(255) NOT NULL DEFAULT 'inherit',
                `status_cancelation` VARCHAR(255) NOT NULL DEFAULT 'inherit',
                `status_refund` VARCHAR(255) NOT NULL DEFAULT 'inherit',
                `status_partial_refund` VARCHAR(255) NOT NULL DEFAULT 'inherit',
                `status_debit` VARCHAR(255) NOT NULL DEFAULT 'inherit',
                `status_reminder` VARCHAR(255) NOT NULL DEFAULT 'inherit',
                `status_vauthorization` VARCHAR(255) NOT NULL DEFAULT 'inherit',
                `status_vsettlement` VARCHAR(255) NOT NULL DEFAULT 'inherit',
                `status_transfer` VARCHAR(255) NOT NULL DEFAULT 'inherit',
                `status_invoice` VARCHAR(255) NOT NULL DEFAULT 'inherit',
                `status_failed` VARCHAR(255) NOT NULL DEFAULT 'inherit',
                `extra_config` JSON NULL,
                `created_at` DATETIME(3) NOT NULL,
                `updated_at` DATETIME(3) NULL,
                PRIMARY KEY (`id`),
                CONSTRAINT `json.payone_commerce_platform_payment_profile.extra_config`
                    CHECK (JSON_VALID(`extra_config`)),
                UNIQUE KEY `uniq.pcp.profile.scope` (`payment_method_id`, `scope_id`),
                KEY `fk.payone_commerce_platform_payment_profile.sales_channel_id` (`sales_channel_id`),
                CONSTRAINT `fk.payone_commerce_platform_payment_profile.payment_method_id`
                    FOREIGN KEY (`payment_method_id`) REFERENCES `payment_method` (`id`) ON DELETE CASCADE,
                CONSTRAINT `fk.payone_commerce_platform_payment_profile.sales_channel_id`
                    FOREIGN KEY (`sales_channel_id`) REFERENCES `sales_channel` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL,
        );
    }

    private function createTransactionTable(Connection $connection): void
    {
        $connection->executeStatement(
            <<<'SQL'
            CREATE TABLE IF NOT EXISTS `payone_commerce_platform_transaction` (
                `order_transaction_id` BINARY(16) NOT NULL,
                `order_transaction_version_id` BINARY(16) NOT NULL,
                `order_id` BINARY(16) NOT NULL,
                `sales_channel_id` BINARY(16) NOT NULL,
                `payment_method_id` BINARY(16) NOT NULL,
                `merchant_id` VARCHAR(100) NOT NULL,
                `merchant_reference` VARCHAR(100) NOT NULL,
                `environment` VARCHAR(16) NOT NULL,
                `technical_name` VARCHAR(100) NOT NULL,
                `commerce_case_id` VARCHAR(100) NULL,
                `checkout_id` VARCHAR(100) NULL,
                `payment_execution_id` VARCHAR(100) NULL,
                `payment_id` VARCHAR(100) NULL,
                `amount` BIGINT NOT NULL,
                `currency` CHAR(3) NOT NULL,
                `state` VARCHAR(24) NOT NULL DEFAULT 'new',
                `active_order_id` BINARY(16) GENERATED ALWAYS AS (
                    CASE
                        WHEN `state` NOT IN ('new', 'rejected', 'failed', 'cancelled')
                        THEN `order_id`
                        ELSE NULL
                    END
                ) STORED,
                `payment_flow` VARCHAR(16) NOT NULL DEFAULT 'order',
                `snapshot` JSON NULL,
                `redirect_url` TEXT NULL,
                `return_url` TEXT NULL,
                `return_token` CHAR(32) NULL,
                `return_pending_until` DATETIME(3) NULL,
                `last_webhook_at` DATETIME(3) NULL,
                `next_sync_at` DATETIME(3) NULL,
                `sync_attempts` INT NOT NULL DEFAULT 0,
                `lock_owner` CHAR(32) NULL,
                `locked_until` DATETIME(3) NULL,
                `created_at` DATETIME(3) NOT NULL,
                `updated_at` DATETIME(3) NOT NULL,
                PRIMARY KEY (`order_transaction_id`),
                UNIQUE KEY `uniq.pcp.reference` (`merchant_reference`),
                UNIQUE KEY `uniq.pcp.order.payment` (`active_order_id`),
                UNIQUE KEY `uniq.pcp.checkout` (`merchant_id`, `environment`, `checkout_id`),
                UNIQUE KEY `uniq.pcp.return_token` (`return_token`),
                KEY `idx.pcp.transaction.version` (`order_transaction_id`, `order_transaction_version_id`),
                KEY `idx.pcp.case` (`merchant_id`, `environment`, `commerce_case_id`),
                KEY `idx.pcp.payment` (`merchant_id`, `environment`, `payment_id`),
                KEY `idx.pcp.execution` (`merchant_id`, `environment`, `payment_execution_id`),
                KEY `idx.pcp.order` (`order_id`),
                KEY `idx.pcp.sync` (`next_sync_at`, `state`),
                CONSTRAINT `fk.pcp.transaction` FOREIGN KEY (`order_transaction_id`, `order_transaction_version_id`)
                    REFERENCES `order_transaction` (`id`, `version_id`) ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL,
        );
    }

    private function createWebhookTable(Connection $connection): void
    {
        $connection->executeStatement(
            <<<'SQL'
            CREATE TABLE IF NOT EXISTS `payone_commerce_platform_webhook` (
                `event_id` VARCHAR(100) NOT NULL,
                `merchant_id` VARCHAR(100) NOT NULL,
                `environment` VARCHAR(16) NOT NULL,
                `type` VARCHAR(100) NOT NULL,
                `body_hash` CHAR(64) NOT NULL,
                `created_at` DATETIME(3) NOT NULL,
                PRIMARY KEY (`merchant_id`, `environment`, `event_id`),
                KEY `idx.pcp.webhook.created` (`created_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL,
        );
    }

    private function createOperationTable(Connection $connection): void
    {
        $connection->executeStatement(
            <<<'SQL'
            CREATE TABLE IF NOT EXISTS `payone_commerce_platform_operation` (
                `id` CHAR(32) NOT NULL,
                `order_transaction_id` BINARY(16) NOT NULL,
                `operation` VARCHAR(24) NOT NULL,
                `request_hash` CHAR(64) NOT NULL,
                `request` JSON NOT NULL,
                `before_snapshot` JSON NOT NULL,
                `state` VARCHAR(24) NOT NULL,
                `created_at` DATETIME(3) NOT NULL,
                `updated_at` DATETIME(3) NOT NULL,
                PRIMARY KEY (`id`),
                KEY `idx.pcp.operation.transaction` (`order_transaction_id`),
                CONSTRAINT `fk.pcp.operation.transaction` FOREIGN KEY (`order_transaction_id`)
                    REFERENCES `payone_commerce_platform_transaction` (`order_transaction_id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL,
        );
    }

    private function createAftersalesQueueTable(Connection $connection): void
    {
        $connection->executeStatement(
            <<<'SQL'
            CREATE TABLE IF NOT EXISTS `payone_commerce_platform_aftersales_queue` (
                `id` CHAR(32) NOT NULL,
                `order_transaction_id` BINARY(16) NOT NULL,
                `operation` VARCHAR(24) NOT NULL,
                `selection` JSON NOT NULL,
                `state` VARCHAR(24) NOT NULL DEFAULT 'pending',
                `attempts` INT NOT NULL DEFAULT 0,
                `next_attempt_at` DATETIME(3) NOT NULL,
                `created_at` DATETIME(3) NOT NULL,
                PRIMARY KEY (`id`),
                KEY `idx.pcp.queue.due` (`state`, `next_attempt_at`),
                CONSTRAINT `fk.pcp.queue.transaction` FOREIGN KEY (`order_transaction_id`)
                    REFERENCES `payone_commerce_platform_transaction` (`order_transaction_id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL,
        );
    }
}
