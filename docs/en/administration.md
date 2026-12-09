# Administration

What the plugin adds to the Shopware Administration. The sources are in [src/Resources/app/administration/src](../../src/Resources/app/administration/src); the built files are committed under `src/Resources/public/administration/` (see [release](release.md)).

## Payment profiles

*Settings > Plugins > PAYONE Commerce* (module `payone-payment_profile`, role `pcp_payment_profile`).

- **List:** payment method, technical name, active, authorization method, sales channel ("All sales channels" for global profiles). Search, filters (payment method, sales channel, authorization method, active), **Test all** and **Test connection** per profile, create, inline edit, delete.
- **Detail, tab Base:** payment method (only `pcp_*`, fixed after creation), sales channel (empty = all), active, merchant ID, authorization method ("Inherit" shows the current inherited value), provider settings, live and test credentials, each with its own **Test connection** button. A stored secret is never shown again; it can be replaced or reset to the plugin configuration.
- **Tab Status mapping:** the 15 status fields, grouped into capture & payment, refunds & cancellation and other events. "Inherit" shows the inherited value.
- **Tab Log:** the plugin log filtered by the payment method (role `pcp_log`).
- **Tab Webhooks:** the webhook URL and the webhooks received for the profile's merchant ID (its own or the inherited one, role `pcp_log`).
- Apple Pay profiles additionally have the upload of certificate and private key.

The connection test calls the PAYONE authentication endpoint with the given or effective credentials and logs the result with type `configuration`.

On the detail page of a payment method (*Settings > Payment methods*) a card lists the PAYONE profiles of that method.

## Plugin log

Module `payone-commerce_platform_log`, reached through the plugin's sidebar menu (role `pcp_log`).

- **List:** level, message, payment method, order, type, environment, date. Filters by type (`api_request`, `webhook`, `status_sync`, `aftersales`, `configuration`, `general`), level, environment, payment method and order.
- **Detail:** metadata, the PAYONE operation, the recorded HTTP exchanges (request and response bodies, status, duration) and the context. All data is sanitized before it is written (see [data](data.md#logs)).
- Read-only; entries are deleted by the retention setting `keepLogsDays`.

## Webhooks

Module `payone-commerce_platform_webhook`, reachable from the plugin's side menu (role `pcp_log`).

- **Webhook URL** to copy, which has to be registered as the webhook endpoint in the PAYONE portal (the same for all sales channels and profiles). The same card is also in the plugin configuration and in the Webhooks tab of each payment profile.
- **Received webhooks** of the last 30 days from `payone_commerce_platform_webhook`: received at, event, environment, merchant ID, event ID; filter by environment. Only webhooks for transactions of this shop are stored.
- A notice shows the last webhook rejected for an invalid signature (from the plugin log), e.g. after a wrong API key or secret.

## PAYONE tab in the order

Route `sw.order.detail.pcp` ([extensions/sw-order](../../src/Resources/app/administration/src/extensions/sw-order)), visible with `order.viewer`.

- Per transaction: payment method, amount, status, environment, payment flow (`order` or `execution`), link to the profile, Commerce Case ID and Checkout ID.
- **Refresh** reads the current state from PAYONE (`order:update`).
- **Capture**, **Cancel** (only in flow `order`), **Refund**, **Pause** (only BNPL in state paid, after a warning): with item and quantity selection, a reason and, for captures, a "final" option. Refunds in flow `execution` are amount-based. Carts with a discount line can only be processed as a whole. These actions need `order:update` and `order_transaction:update`.
- Cards with the API and status logs of the order and the list of manual and automatic operations.

**BNPL pause:** the first Payment Execution call permanently disables PAYONE's order management for this checkout; afterwards only amount-based refunds are possible. The dialog says so before the action.

## Update notice

With the setting `updateCheck` (default on) and the privilege `system.plugin_maintain`:

- a dashboard card "PAYONE Commerce Platform update available" with the changelog of every newer version (in the Administration language, falling back to English) and update instructions;
- a one-time notification per user and version with a link to the GitHub release.

Versions come from Packagist (`payone-gmbh/pcp-shopware-6`), changelogs from `changelog/<de|en>/<version>.md` in the PAYONE repository on GitHub. Only stable versions that fit the installed Shopware version are offered. See [UpdateChecker.php](../../src/UpdateCheck/UpdateChecker.php).

[Index](index.md) · [Deutsch](../de/administration.md)
