# Überblick

Shopware-6.7-Plugin, das einen Shop an die **PAYONE Commerce Platform (PCP)** anbindet: Checkout mit acht Zahlungsarten, Zahlungsstatus von PAYONE, Webhooks und Aftersales (Capture, Storno, Erstattung) aus der Administration oder automatisch aus Bestell- und Lieferstatus.

## Kontext

- **Paket:** `payone-gmbh/pcp-shopware-6`, Plugin-Klasse `PayoneCommercePlatform\Shopware6\PayoneCommercePlatform`, Version 7.0.0, Lizenz MIT.
- **Entwickelt von** der Net Inventors GmbH für die PAYONE GmbH. Entwickelt wird in GitLab; Releases erscheinen im PAYONE-Repository auf GitHub (siehe [Release](release.md)).
- **Voraussetzungen:** PHP ≥ 8.2, Shopware 6.7 (`shopware/core`, `administration`, `storefront` ≥ 6.7.0.0 < 6.8), PAYONE-Server-SDK `payone-gmbh/pcp-serversdk-php` ^1.14, `netinventors/shopware6-plugin-installer` ^7.1.1. Im Browser: PAYONE-Client-SDK `pcp-client-javascript-sdk` 1.4.0 (im Storefront-Build enthalten).
- **Einrichtungsanleitung für Kunden:** [INTEGRATION.md](../../INTEGRATION.md). Sie liegt dem Release-ZIP bei und beschreibt Einrichtung, Webhooks, Aftersales und den Teststand.

## Zahlungsarten

| Zahlungsart                      | Technischer Name           | PAYONE-Produkt | Ablauf                                                                 |
| -------------------------------- | -------------------------- | -------------- | ---------------------------------------------------------------------- |
| Kreditkarte                      | `pcp_card`                 | je Scheme      | Gehosteter Tokenizer (iframe); der Shop sieht nur ein Processing-Token |
| Apple Pay                        | `pcp_apple_pay`            | 302            | Wallet im normalen Checkout; Merchant Validation über den Shop         |
| Google Pay                       | `pcp_google_pay`           | 320            | Wallet im normalen Checkout                                            |
| PayPal                           | `pcp_paypal_v2`            | 840            | Weiterleitung                                                          |
| Wero                             | `pcp_wero`                 | 900            | Weiterleitung, immer Direktverkauf, EUR, konfigurierte Länder          |
| SEPA-Lastschrift                 | `pcp_debit`                | 771            | Ohne Weiterleitung; IBAN und Mandat im Checkout                        |
| PAYONE gesicherter Rechnungskauf | `pcp_secured_invoice`      | 3390           | BNPL mit Geräte-Fingerprint, Geburtsdatum, Zustimmung; DE/AT, EUR      |
| PAYONE gesicherte Lastschrift    | `pcp_secured_direct_debit` | 3392           | Wie Rechnungskauf, zusätzlich Bankdaten und Mandat; nicht für Firmen   |

Nicht enthalten: Express-Checkout, Ratenkauf, gespeicherte Karten oder Wallet-Tokens, Click to Pay.

## Architektur auf einen Blick

```mermaid
flowchart LR
    Customer[Browser des Kunden] -->|Checkout, Tokens| SF[Storefront: Twig + JS]
    SF --> Handler[Payment-Handler]
    Handler --> Orch[PaymentOrchestrator]
    Orch -->|Server-SDK| PCP[(PAYONE Commerce Platform)]
    PCP -->|Rückleitung| Return[/pcp/return/]
    PCP -->|Webhook| WH[Webhook-Endpunkt]
    WH --> Sync[CheckoutSynchronizer]
    Task[Scheduled Task sync_payments] --> Sync
    Sync -->|GET Checkout| PCP
    Sync --> State[Shopware-Transaktionsstatus]
    Admin[Administration] -->|Capture / Erstattung / Storno / Pause| AS[AftersalesService]
    OrderEvents[Bestell- und Lieferstatus] --> Queue[Aftersales-Warteschlange] --> AS
    AS -->|Order Management / Payment Execution| PCP
```

Der Zahlungsstatus kommt immer aus einem **GET des PAYONE-Checkouts**. Webhooks, die Rückkehr des Kunden, der Scheduled Task und die Administration lösen nur dieses GET aus. Details in [Architektur](architecture.md).

[Index](index.md) · [English](../en/overview.md)
