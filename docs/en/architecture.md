# Architecture

How the plugin is built: code layout, the payment flow, status synchronization, webhooks, aftersales and all routes.

## Code layout

| Directory                                                        | Content                                                                                                                  |
| ---------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------ |
| [src/Core/Payone](../../src/Core/Payone)                         | Wrapper around the PAYONE server SDK: gateway interfaces (`Contract`), SDK adapters, DTOs, requests, mappers, exceptions |
| [src/Integration/Payment](../../src/Integration/Payment)         | Payment flow: orchestrator, abstract handler, checkout snapshot and binding, state synchronization                       |
| [src/Integration/Aftersales](../../src/Integration/Aftersales)   | Capture, refund, cancel, pause; automatic queue; Click & Collect                                                         |
| [src/Integration/Webhook](../../src/Integration/Webhook)         | Webhook processing and payload validation                                                                                |
| [src/Integration/Persistence](../../src/Integration/Persistence) | DBAL stores for transactions, operations and the queue; per-transaction lock                                             |
| [src/Integration/Security](../../src/Integration/Security)       | Webhook signature and key lookup, storefront CSRF guard, log sanitizer                                                   |
| [src/Integration/Logging](../../src/Integration/Logging)         | API audit and HTTP exchange recorder                                                                                     |
| [src/Provider](../../src/Provider)                               | One directory per provider: payment method, handler, settings struct, denormalizer, own controllers and subscribers      |
| [src/Controller](../../src/Controller)                           | Admin API and storefront controllers                                                                                     |
| [src/Core/Content](../../src/Core/Content)                       | DAL entities payment profile and log                                                                                     |
| [src/ScheduledTask](../../src/ScheduledTask)                     | Sync, log cleanup, update check                                                                                          |
| [src/UpdateCheck](../../src/UpdateCheck)                         | Version check against Packagist and GitHub                                                                               |
| [src/Resources/app](../../src/Resources/app)                     | Storefront JS and Administration sources                                                                                 |
| [src/Resources/views](../../src/Resources/views)                 | Storefront Twig templates                                                                                                |
| [src/Resources/config](../../src/Resources/config)               | Services, routes, `config.xml`, the list of payment methods                                                              |

Services are wired in [services.php](../../src/Resources/config/services.php) and `services/*.php`. Handlers, denormalizers, controllers and subscribers under `src/Provider` are registered automatically ([provider.php](../../src/Resources/config/services/provider.php)).

### Adding or removing a provider

1. Create `src/Provider/<Name>/` with `PaymentMethod/` (UUID, technical name, translations, defaults), `PaymentHandler/` (extends `AbstractPcpPaymentHandler`), `Struct/` and `Serializer/` for the settings.
2. Add the payment method class to [payment_methods.php](../../src/Resources/config/payment_methods.php).
3. Browser code: an entry in the `PROVIDERS` map of [pcp-payment.plugin.js](../../src/Resources/app/storefront/src/pcp-payment.plugin.js) and Twig partials under `src/Resources/views/storefront/component/payment/provider/<provider>/`.
4. Administration: the label `pcpAdmin.paymentMethods.<technical name>` and, if it has settings, the component `payone-commerce-platform-<name>-extra-config`.

UUIDs and technical names of existing payment methods must never change; they are stored in the database.

## Payment flow

```mermaid
sequenceDiagram
    participant B as Browser
    participant S as Shopware
    participant P as Plugin
    participant PCP as PAYONE
    B->>S: submit order (pcpPayment[...] incl. CSRF)
    S->>P: validate(): CSRF, provider input check
    S->>P: pay()
    P->>PCP: createCommerceCase (customer, cart, payment method)
    PCP-->>P: checkout + redirect URL
    P-->>B: redirect (or direct finalize, e.g. SEPA)
    B->>P: GET /pcp/return/{token}
    P-->>B: 302 to Shopware finalize URL
    S->>P: finalize()
    P->>PCP: GET checkout (unless a webhook already updated it)
    P->>S: transaction state
```

1. **Confirm page:** [CheckoutSubscriber](../../src/Subscriber/CheckoutSubscriber.php) adds the options of the selected method (mode, amount, locale, provider settings, CSRF token). Unavailable methods are removed by availability subscribers (Apple Pay browser support, BNPL and Wero country and currency rules).
2. **Browser:** [pcp-payment.plugin.js](../../src/Resources/app/storefront/src/pcp-payment.plugin.js) loads the provider (card tokenizer, Apple Pay, Google Pay, BNPL fingerprint), collects the token and submits the order once.
3. **`validate()`** ([AbstractPcpPaymentHandler](../../src/Integration/Payment/AbstractPcpPaymentHandler.php)): CSRF, provider input, credentials. It always returns `null`, so nothing is stored in `validation_data`.
4. **`pay()`** → [PaymentOrchestrator](../../src/Integration/Payment/PaymentOrchestrator.php): creates the transaction row (`merchant_reference = sw-<transaction id>`), takes the transaction lock, refuses a second active payment of the same order, builds the cart and customer ([OrderSnapshotBuilder](../../src/Integration/Payment/OrderSnapshotBuilder.php)) and calls `createCommerceCase`. The state is stored as `creating` before the call. A definitive 4xx answer sets `rejected`; timeouts and server errors set `unknown` and trigger a sync, the request is never repeated blindly.
5. **Return:** PAYONE limits return URLs to 200 characters, so the plugin issues a short token URL `/pcp/return/{token}` that redirects to Shopware's finalize URL while the **return window** is open (`core.cart.paymentFinalizeTransactionTime`, default 30 minutes).
6. **`finalize()`:** waits up to 500 ms for a webhook, otherwise reads the checkout from PAYONE. Rejected payments are reported to Shopware, which fails the transaction.
7. **Finish page:** if the state is still open, [pcp-status.plugin.js](../../src/Resources/app/storefront/src/pcp-status.plugin.js) polls `/pcp/status/{transactionId}` (cached state, no PAYONE call per poll).

Retries: a new attempt after a failed payment gets the merchant reference `sw-<id>-2`, `-3`, …

Optionally (plugin setting "Order number as merchant reference") the merchant reference is `<prefix><sales channel prefix><order number>`, e.g. `SHOP1-DE-10001`, with `-2`, `-3`, … for retries and further transactions of the same order. It is only used when it consists of letters, digits and `-` and is at most 32 characters long (PCP limit 40, SEPA mandate reference 35). If it fits into 20 characters it is also the payment reference (`orderReference`); otherwise that stays the first 20 characters of the transaction ID. Webhooks are matched by this reference only on an exact match.

## Status synchronization

[CheckoutSynchronizer](../../src/Integration/Payment/CheckoutSynchronizer.php) reads the checkout (`GET checkout`), checks that items, amounts and currency still match the stored cart ([CheckoutBinding](../../src/Integration/Payment/CheckoutBinding.php)), stores the snapshot and derives the state ([CheckoutSnapshot::state()](../../src/Integration/Payment/CheckoutSnapshot.php)): chargeback, refunded / refunded_partially, authorized, paid / paid_partially, cancelled, failed or pending. `collectedAmount` from PAYONE already excludes refunds.

[TransactionStateSynchronizer](../../src/Integration/Payment/TransactionStateSynchronizer.php) moves the Shopware transaction there with the action from the [status mapping](configuration.md#status-mapping):

- Only documented transitions of the core state machine, at most four steps. Detours only through `reopen` and `process`; through `paid` only when the target means collected money (refunded, chargeback). An unpaid order never passes through "paid".
- No downgrades: pending never overrides a settled state, authorized does not override paid or refunded, paid does not override refunded, failed and cancelled are not swapped.
- While the customer return is pending, failed and cancelled are left to Shopware.

**Triggers of a sync:**

| Trigger                                                        | When                                                                                                   |
| -------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------ |
| Customer return (`finalize()`)                                 | After the redirect back                                                                                |
| Webhook                                                        | Immediately within the webhook request                                                                 |
| Scheduled task `payone_commerce_platform.sync_payments` (60 s) | Due rows: pending +1 min, authorized +1 h, otherwise daily; daily polling stops 30 days after creation |
| Administration *Refresh*                                       | Manually in the PAYONE tab                                                                             |

On errors the task backs off (`min(3600, 30 · 2^n)` seconds) and stops after 48 attempts with an error log; a webhook or a manual refresh schedules the transaction again.

## Webhooks

Endpoint `POST /api/_action/payone-commerce-platform/webhook` ([WebhookController](../../src/Controller/WebhookController.php)), without Admin API login.

- **Signature:** `X-GCS-KeyId` selects the API key (plugin configuration or profile), `X-GCS-Signature` is the Base64 HMAC-SHA256 of the raw body with the API secret ([WebhookSignature](../../src/Integration/Security/WebhookSignature.php)). Body ≤ 1 MiB, JSON depth ≤ 32.
- **Matching:** by checkout, payment execution, payment, commerce case ID or merchant reference within merchant and environment.
- **Deduplication:** table `payone_commerce_platform_webhook`; the same event ID with a different body is refused (409).
- **Effect:** a webhook **never sets a payment state itself**. It marks the transaction for refresh and immediately reads the checkout from PAYONE. Anyone who knows the API secret could sign webhooks; the state therefore comes from PAYONE only.
- **Responses:** 204 processed or ignored, 400/401/409/413 invalid, 503 with `Retry-After: 2` if the transaction is still being created or an error occurred (PAYONE retries).

## Aftersales

[AftersalesService](../../src/Integration/Aftersales/AftersalesService.php) runs `capture`, `refund`, `cancel` and `pause` under the transaction lock:

- **Idempotency:** each operation has a UUID and a request hash (table `payone_commerce_platform_operation`). The same ID with other parameters is refused; while an operation is unresolved, no other financial action starts.
- **Order management** (default flow): capture → `deliver`, refund → `return`, cancel → `cancel`, full or partial by items. Carts with a discount line only allow full operations (PAYONE restriction).
- **Payment execution** (after a BNPL pause or when PAYONE allows only that): amount-based refunds up to the collected amount.
- **Unclear results:** a request is marked before it is sent. After a timeout it is not repeated; the next GET confirms or rejects it ([OperationReconciler](../../src/Integration/Aftersales/OperationReconciler.php)).

**Automatic aftersales** ([AftersalesSubscriber](../../src/Subscriber/AftersalesSubscriber.php), setting `automaticAftersales`): order → cancelled = cancel, delivery → shipped = capture, delivery → returned = refund. Jobs go into `payone_commerce_platform_aftersales_queue` and are processed by the sync task (5 per run, backoff, at most 10 attempts). A cancel waits for an older pending capture. Jobs that cannot be processed end in state `review`; nothing moves them out automatically, the order has to be checked in the PAYONE tab.

**Click & Collect** ([PickupStateSynchronizer](../../src/Integration/Aftersales/PickupStateSynchronizer.php)): for shipping methods in `pickupShippingMethodIds` the delivery state is taken from the PAYONE item statuses. These transitions do not trigger aftersales again.

## Routes

### Storefront

| Method | Path                                                             | Purpose                                                                         |
| ------ | ---------------------------------------------------------------- | ------------------------------------------------------------------------------- |
| GET    | `/pcp/return/{token}`                                            | Short return URL, redirects to Shopware's finalize URL during the return window |
| GET    | `/pcp/status/{transactionId}`                                    | Payment state for the finish page (customer must own the order)                 |
| POST   | `/pcp/token`                                                     | Authentication token for the hosted card form (throttled)                       |
| POST   | `/pcp/apple/merchant`                                            | Apple Pay merchant validation (throttled, only Apple gateway URLs)              |
| GET    | `/.well-known/apple-developer-merchantid-domain-association.txt` | Apple Pay domain verification file of the sales channel                         |

Storefront POST routes require the CSRF header `X-Pcp-Csrf`, `Sec-Fetch-Site: same-origin` and a matching `Origin`. There are no Store API routes.

### Admin API (`/api/_action/payone-commerce-platform/…`)

| Method            | Path                                                            | ACL                                                         |
| ----------------- | --------------------------------------------------------------- | ----------------------------------------------------------- |
| POST              | `webhook`                                                       | none (HMAC signature)                                       |
| GET               | `config`                                                        | `payone_commerce_platform_payment_profile:read`             |
| POST              | `test-connection`, `test-connection/all`                        | `payone_commerce_platform_payment_profile:update`           |
| GET               | `order/{orderId}`                                               | `order:read`                                                |
| POST              | `transaction/{transactionId}/refresh`                           | `order:update`                                              |
| POST              | `transaction/{transactionId}/{action}`                          | `order:update`, `order_transaction:update`                  |
| GET, POST         | `update-check`, `update-check/notified`                         | `system.plugin_maintain`                                    |
| GET               | `webhooks`                                                      | `payone_commerce_platform_log:read`                         |
| GET, POST, DELETE | `apple-pay-certificate/{profileId}[/certificate\|/private-key]` | `payone_commerce_platform_payment_profile:read` / `:update` |

## PAYONE API

All calls go through [ApiAudit](../../src/Integration/Logging/ApiAudit.php) (logging) and the gateways in [src/Core/Payone/Adapter/Sdk](../../src/Core/Payone/Adapter/Sdk). Host: PAYONE `preprod` for test, `prod` for live. HTTP client: connect timeout 5 s, total timeout 20 s, no redirects. [SdkResponseCompatibility](../../src/Core/Payone/Adapter/Sdk/SdkResponseCompatibility.php) removes empty `paymentProduct3392SpecificInput` objects the SDK cannot parse.

| Operation                                      | Used for                                      |
| ---------------------------------------------- | --------------------------------------------- |
| `createCommerceCase`                           | Starting a payment                            |
| `getCommerceCases`                             | Recovering a checkout after an unclear create |
| `getCheckout`                                  | Every status sync                             |
| `getAuthenticationTokens`                      | Card tokenizer token, connection test         |
| Order management `deliver`, `return`, `cancel` | Capture, refund, cancel                       |
| Payment execution `pause`, `refund`            | BNPL pause and amount-based refunds           |

[Index](index.md) · [Deutsch](../de/architecture.md)
