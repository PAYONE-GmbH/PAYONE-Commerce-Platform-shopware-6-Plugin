# Overview

Shopware 6.7 plugin that connects a shop to the **PAYONE Commerce Platform (PCP)**: checkout with eight payment methods, payment status from PAYONE, webhooks, and aftersales (capture, cancel, refund) from the Administration or automatically from order and delivery states.

## Context

- **Package:** `payone-gmbh/pcp-shopware-6`, plugin class `PayoneCommercePlatform\Shopware6\PayoneCommercePlatform`, version 7.0.0, license MIT.
- **Developed by** Net Inventors GmbH for PAYONE GmbH. Development happens in GitLab; releases are published in the PAYONE repository on GitHub (see [release](release.md)).
- **Requirements:** PHP ≥ 8.2, Shopware 6.7 (`shopware/core`, `administration`, `storefront` ≥ 6.7.0.0 < 6.8), PAYONE server SDK `payone-gmbh/pcp-serversdk-php` ^1.14, `netinventors/shopware6-plugin-installer` ^7.1.1. In the browser: PAYONE client SDK `pcp-client-javascript-sdk` 1.4.0 (bundled into the storefront build).
- **Customer-facing setup guide:** [INTEGRATION.md](../../INTEGRATION.md) (German). It is part of the release ZIP and describes setup, webhooks, aftersales and the test status.

## Payment methods

| Payment method              | Technical name             | PAYONE product | Flow                                                               |
| --------------------------- | -------------------------- | -------------- | ------------------------------------------------------------------ |
| Credit card                 | `pcp_card`                 | per scheme     | Hosted tokenizer (iframe); the shop only sees a processing token   |
| Apple Pay                   | `pcp_apple_pay`            | 302            | Wallet in the normal checkout; merchant validation by the shop     |
| Google Pay                  | `pcp_google_pay`           | 320            | Wallet in the normal checkout                                      |
| PayPal                      | `pcp_paypal_v2`            | 840            | Redirect                                                           |
| Wero                        | `pcp_wero`                 | 900            | Redirect, always direct sale, EUR, configured countries            |
| SEPA direct debit           | `pcp_debit`                | 771            | No redirect; IBAN and mandate in the checkout                      |
| PAYONE Secured Invoice      | `pcp_secured_invoice`      | 3390           | BNPL with device fingerprint, date of birth, consent; DE/AT, EUR   |
| PAYONE Secured Direct Debit | `pcp_secured_direct_debit` | 3392           | Like Secured Invoice plus bank data and mandate; not for companies |

Not included: express checkout, installments, stored cards or wallet tokens, Click to Pay.

## Architecture at a glance

```mermaid
flowchart LR
    Customer[Customer browser] -->|checkout, tokens| SF[Storefront: Twig + JS]
    SF --> Handler[Payment handlers]
    Handler --> Orch[PaymentOrchestrator]
    Orch -->|server SDK| PCP[(PAYONE Commerce Platform)]
    PCP -->|redirect back| Return[/pcp/return/]
    PCP -->|webhook| WH[Webhook endpoint]
    WH --> Sync[CheckoutSynchronizer]
    Task[Scheduled task sync_payments] --> Sync
    Sync -->|GET checkout| PCP
    Sync --> State[Shopware transaction state]
    Admin[Administration] -->|capture / refund / cancel / pause| AS[AftersalesService]
    OrderEvents[Order and delivery states] --> Queue[Aftersales queue] --> AS
    AS -->|order management / payment execution| PCP
```

The payment state always comes from a **GET of the PAYONE checkout**. Webhooks, the customer's return, the scheduled task and the Administration only trigger that GET. Details in [architecture](architecture.md).

[Index](index.md) · [Deutsch](../de/overview.md)
