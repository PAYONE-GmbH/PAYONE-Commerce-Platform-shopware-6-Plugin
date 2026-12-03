# Operations

Installing, updating and running the plugin in a shop, and what has to run in the background.

## Install

The plugin needs its PHP dependencies through Composer in the Shopware project (`payone-gmbh/pcp-serversdk-php`, `netinventors/shopware6-plugin-installer`).

- **Composer** (once the package is on Packagist): `composer require payone-gmbh/pcp-shopware-6`. The built Storefront and Administration assets are part of the tagged version.
- **ZIP** from the GitHub release: upload under *Extensions > My extensions*, or unpack to `custom/plugins/PayoneCommercePlatform`. The ZIP contains no PHP `vendor`, so the dependencies above still have to be installed with Composer.

Then in the Shopware project:

```bash
bin/console plugin:refresh
bin/console plugin:install --activate PayoneCommercePlatform
bin/console assets:install
bin/console theme:compile
bin/console cache:clear
bin/console scheduled-task:register
```

Installing creates the eight payment methods and assigns them to all sales channels. **It creates no payment profiles**: create at least one profile per payment method you want to offer (see [configuration](configuration.md)), assign the methods to the sales channels and enter merchant ID and credentials.

## Update

```bash
bin/console plugin:refresh
bin/console plugin:update PayoneCommercePlatform
bin/console assets:install
bin/console theme:compile
bin/console cache:clear
bin/console scheduled-task:register
```

The update only upserts the payment methods (names, handler); the sales channel assignment and `afterOrderEnabled` stay as the merchant set them. The Administration shows a notice when a newer version exists (see [administration](administration.md#update-notice)).

## Webhook

Register in the PAYONE portal:

```text
https://<shop-domain>/api/_action/payone-commerce-platform/webhook
```

The signature is checked with the API secret that belongs to the key ID PAYONE sends. Test and live must use different API keys. Credentials of older transactions have to stay configured as long as such transactions are open.

## Background processing

The plugin relies on Shopware's scheduled tasks and message queue; both must run continuously, for example as supervised services:

```bash
bin/console scheduled-task:run --time-limit=60
bin/console messenger:consume async low_priority --time-limit=60 --memory-limit=256M
```

The transport names depend on the shop's messenger configuration; the plugin defines no transport of its own.

| Task                                     | Interval | Purpose                                                                            |
| ---------------------------------------- | -------- | ---------------------------------------------------------------------------------- |
| `payone_commerce_platform.sync_payments` | 60 s     | Runs the aftersales queue, then reconciles up to 10 due transactions (45 s budget) |
| `payone_commerce_platform.clean_log`     | daily    | Deletes webhook records older than 30 days and log rows older than `keepLogsDays`  |
| `payone_commerce_platform.update_check`  | daily    | Version check (only with `updateCheck` on)                                         |

Without a running task worker, payments that end without the customer's return, delayed captures and automatic aftersales are not processed.

## Logs and monitoring

- Plugin log in the Administration (sidebar menu of the plugin, role `pcp_log`) with filters by type, level, environment, payment method and order.
- Use at least log level Info (`minimumLogLevel` = 200 or lower) to see successful API calls and webhooks.
- Watch for:
  - `status_sync` errors "PAYONE reconciliation stopped after repeated errors": the transaction is no longer polled; use *Refresh* in the order's PAYONE tab.
  - `aftersales` warnings about jobs in `review`: an automatic capture, cancel or refund needs a manual check.
  - `webhook` warnings about rejected signatures (logged at most every 5 minutes): wrong secret or key ID.
- Whether records also reach `var/log` depends on the shop's Monolog configuration; they are sanitized either way.

## Common tasks

| Task                             | How                                                                                                |
| -------------------------------- | -------------------------------------------------------------------------------------------------- |
| Check credentials                | *Test connection* in the payment profile, or *Test all* in the profile list                        |
| Reconcile a payment              | Order → PAYONE tab → *Refresh*                                                                     |
| Capture, refund, cancel manually | Order → PAYONE tab                                                                                 |
| Switch test/live                 | Plugin configuration `environment` per sales channel; existing transactions keep their environment |
| Rotate the Apple Pay certificate | Upload the new certificate and key in the Apple Pay profile                                        |
| After changing `APP_SECRET`      | Upload the Apple Pay private key again                                                             |

[Index](index.md) · [Deutsch](../de/operations.md)
