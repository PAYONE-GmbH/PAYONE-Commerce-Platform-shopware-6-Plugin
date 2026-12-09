# Data and persistence

Tables, files and logs the plugin writes, and what happens to them on uninstall. All tables are created by the single migration [Migration1785159649InitialRelease.php](../../src/Migration/Migration1785159649InitialRelease.php).

## Tables

| Table                                       | Access     | Content                                                                                                                 |
| ------------------------------------------- | ---------- | ----------------------------------------------------------------------------------------------------------------------- |
| `payone_commerce_platform_payment_profile`  | DAL entity | Payment profiles (see [configuration](configuration.md#payment-profiles)), including the profile secrets in plain text  |
| `payone_commerce_platform_log`              | DAL entity | Plugin log                                                                                                              |
| `payone_commerce_platform_transaction`      | DBAL       | One row per Shopware order transaction paid with PAYONE: remote IDs, state, snapshot, return token, sync schedule, lock |
| `payone_commerce_platform_webhook`          | DBAL       | Processed webhook events for deduplication (event ID, body hash), kept 30 days                                          |
| `payone_commerce_platform_operation`        | DBAL       | Aftersales operations (capture, refund, cancel, pause) with request hash and state, for idempotency                     |
| `payone_commerce_platform_aftersales_queue` | DBAL       | Jobs of the automatic aftersales                                                                                        |

The DBAL tables are only accessed through [TransactionStore](../../src/Integration/Persistence/TransactionStore.php), [OperationStore](../../src/Integration/Persistence/OperationStore.php) and [AftersalesQueueStore](../../src/Integration/Persistence/AftersalesQueueStore.php).

### `payone_commerce_platform_transaction`

- Primary key `order_transaction_id`; foreign key to `order_transaction` with `ON DELETE CASCADE`.
- Identity: order, sales channel, payment method, `merchant_id`, `environment`, `merchant_reference` (`sw-<transaction id>` or optionally `<prefix><order number>`, with `-2`, `-3` … on retries).
- PAYONE IDs: `commerce_case_id`, `checkout_id`, `payment_execution_id`, `payment_id`.
- `amount` (minor units), `currency`, `state` (`new`, `creating`, `pending`, `authorized`, `paid`, … ), `payment_flow` (`order` or `execution`), `snapshot` (JSON of the last PAYONE checkout state).
- Return: `return_token`, `return_pending_until` (end of the return window).
- Sync: `last_webhook_at`, `next_sync_at`, `sync_attempts`.
- Lock: `lock_owner`, `locked_until` (120-second lease per transaction).
- Unique keys: `merchant_reference`, `(merchant_id, environment, checkout_id)`, `return_token`, and the generated column `active_order_id`, which allows **at most one active PAYONE payment per order**.

Amount, currency and merchant of an existing row cannot be changed ([TransactionStore::ensure()](../../src/Integration/Persistence/TransactionStore.php)).

## Files

| Path (Shopware private filesystem)                               | Content                                                     |
| ---------------------------------------------------------------- | ----------------------------------------------------------- |
| `payone-commerce-platform/apple-pay/<profileId>/merchant_id.pem` | Apple Pay merchant identity certificate (plain text)        |
| `payone-commerce-platform/apple-pay/<profileId>/merchant_id.key` | Private key, encrypted with a key derived from `APP_SECRET` |

During the Apple Pay merchant validation, owner-only temporary copies `pcp-apple-*` are written to the system temp directory and deleted afterwards. Deleting a profile, sales channel or payment method removes the profile's files.

The Apple Pay domain association file is not a file: its text is stored in the profile's `extraConfig` and served at `/.well-known/apple-developer-merchantid-domain-association.txt`.

## System config

| Key                                  | Content                                                |
| ------------------------------------ | ------------------------------------------------------ |
| `PayoneCommercePlatform.config.*`    | Plugin configuration, including the global API secrets |
| `PayoneCommercePlatform.updateCheck` | Last result of the update check                        |

The user config key `payone_commerce_platform.update_check` stores per user which version notice was already shown.

## Logs

- Monolog channel `payone_commerce_platform`. The plugin's handler [DatabaseHandler](../../src/Monolog/DatabaseHandler.php) writes to `payone_commerce_platform_log`, filtered by `minimumLogLevel` of the sales channel.
- [SanitizingProcessor](../../src/Monolog/SanitizingProcessor.php) masks every record of the channel before any handler sees it, so file logs of the shop get the same masked data. [SensitiveDataSanitizer](../../src/Integration/Security/SensitiveDataSanitizer.php) masks by key (tokens, secrets, IBAN, card data, e-mail, phone, address, names, …) and in free text (IBANs, card numbers, long digit runs, JWTs, e-mail addresses, return tokens, URL queries).
- Every PAYONE API call is logged with operation, correlation ID, duration and the HTTP exchange (JSON bodies up to 1 MiB).
- Log types: `api_request`, `webhook`, `status_sync`, `aftersales`, `configuration`, `general`.
- A failing log write never breaks a payment.
- Retention: `keepLogsDays` (default 30 days); log rows are also deleted with their order.

## Uninstall

[PayoneCommercePlatform.php](../../src/PayoneCommercePlatform.php):

| Step                                                             | Keep user data | Delete user data |
| ---------------------------------------------------------------- | :------------: | :--------------: |
| Payment methods are deactivated (not deleted)                    | yes            | yes              |
| Tables transaction, webhook, operation, aftersales queue dropped | –              | yes              |
| Tables payment profile and log dropped                           | –              | yes              |
| Update check config and user config removed                      | –              | yes              |
| Apple Pay certificates and keys deleted                          | –              | yes              |

There is no `updateDestructive` step in the migration.

## Backups

The plugin has no backup function of its own. A shop backup must contain the database tables above and Shopware's private filesystem (Apple Pay files). The Apple Pay private key can only be restored together with the same `APP_SECRET`.

[Index](index.md) · [Deutsch](../de/data.md)
