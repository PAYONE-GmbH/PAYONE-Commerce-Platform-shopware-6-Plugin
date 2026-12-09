# Architektur

Wie das Plugin aufgebaut ist: Code-Struktur, Zahlungsablauf, Statusabgleich, Webhooks, Aftersales und alle Routen.

## Code-Aufbau

| Verzeichnis                                                      | Inhalt                                                                                                                 |
| ---------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------- |
| [src/Core/Payone](../../src/Core/Payone)                         | Hülle um das PAYONE-Server-SDK: Gateway-Interfaces (`Contract`), SDK-Adapter, DTOs, Requests, Mapper, Exceptions       |
| [src/Integration/Payment](../../src/Integration/Payment)         | Zahlungsablauf: Orchestrator, abstrakter Handler, Checkout-Snapshot und -Binding, Statusabgleich                       |
| [src/Integration/Aftersales](../../src/Integration/Aftersales)   | Capture, Erstattung, Storno, Pause; automatische Warteschlange; Click & Collect                                        |
| [src/Integration/Webhook](../../src/Integration/Webhook)         | Webhook-Verarbeitung und Payload-Prüfung                                                                               |
| [src/Integration/Persistence](../../src/Integration/Persistence) | DBAL-Stores für Transaktionen, Vorgänge und Warteschlange; Sperre pro Transaktion                                      |
| [src/Integration/Security](../../src/Integration/Security)       | Webhook-Signatur und Schlüsselsuche, CSRF-Schutz der Storefront, Log-Bereinigung                                       |
| [src/Integration/Logging](../../src/Integration/Logging)         | API-Audit und Aufzeichnung der HTTP-Kommunikation                                                                      |
| [src/Provider](../../src/Provider)                               | Ein Verzeichnis je Provider: Zahlungsart, Handler, Einstellungs-Struct, Denormalizer, eigene Controller und Subscriber |
| [src/Controller](../../src/Controller)                           | Controller für Admin-API und Storefront                                                                                |
| [src/Core/Content](../../src/Core/Content)                       | DAL-Entitäten Zahlungsprofil und Log                                                                                   |
| [src/ScheduledTask](../../src/ScheduledTask)                     | Abgleich, Log-Bereinigung, Update-Prüfung                                                                              |
| [src/UpdateCheck](../../src/UpdateCheck)                         | Versionsprüfung gegen Packagist und GitHub                                                                             |
| [src/Resources/app](../../src/Resources/app)                     | Quellen von Storefront-JS und Administration                                                                           |
| [src/Resources/views](../../src/Resources/views)                 | Twig-Templates der Storefront                                                                                          |
| [src/Resources/config](../../src/Resources/config)               | Services, Routen, `config.xml`, Liste der Zahlungsarten                                                                |

Die Services werden in [services.php](../../src/Resources/config/services.php) und `services/*.php` verdrahtet. Handler, Denormalizer, Controller und Subscriber unter `src/Provider` werden automatisch registriert ([provider.php](../../src/Resources/config/services/provider.php)).

### Provider hinzufügen oder entfernen

1. `src/Provider/<Name>/` anlegen mit `PaymentMethod/` (UUID, technischer Name, Übersetzungen, Standardwerte), `PaymentHandler/` (abgeleitet von `AbstractPcpPaymentHandler`), `Struct/` und `Serializer/` für die Einstellungen.
2. Die Klasse der Zahlungsart in [payment_methods.php](../../src/Resources/config/payment_methods.php) eintragen.
3. Browser-Code: ein Eintrag in der `PROVIDERS`-Map von [pcp-payment.plugin.js](../../src/Resources/app/storefront/src/pcp-payment.plugin.js) und Twig-Partials unter `src/Resources/views/storefront/component/payment/provider/<provider>/`.
4. Administration: die Bezeichnung `pcpAdmin.paymentMethods.<technischer Name>` und, falls es Einstellungen gibt, die Komponente `payone-commerce-platform-<name>-extra-config`.

UUIDs und technische Namen bestehender Zahlungsarten dürfen sich nie ändern; sie stehen in der Datenbank.

## Zahlungsablauf

```mermaid
sequenceDiagram
    participant B as Browser
    participant S as Shopware
    participant P as Plugin
    participant PCP as PAYONE
    B->>S: Bestellung absenden (pcpPayment[...] inkl. CSRF)
    S->>P: validate(): CSRF, Prüfung der Eingaben
    S->>P: pay()
    P->>PCP: createCommerceCase (Kunde, Warenkorb, Zahlungsart)
    PCP-->>P: Checkout + Weiterleitungs-URL
    P-->>B: Weiterleitung (oder direkter Abschluss, z. B. SEPA)
    B->>P: GET /pcp/return/{token}
    P-->>B: 302 auf die Finalize-URL von Shopware
    S->>P: finalize()
    P->>PCP: GET Checkout (außer ein Webhook hat ihn schon aktualisiert)
    P->>S: Transaktionsstatus
```

1. **Bestätigungsseite:** [CheckoutSubscriber](../../src/Subscriber/CheckoutSubscriber.php) ergänzt die Optionen der gewählten Zahlungsart (Modus, Betrag, Locale, Provider-Einstellungen, CSRF-Token). Nicht verfügbare Zahlungsarten entfernen eigene Subscriber (Browser-Unterstützung für Apple Pay, Länder- und Währungsregeln für BNPL und Wero).
2. **Browser:** [pcp-payment.plugin.js](../../src/Resources/app/storefront/src/pcp-payment.plugin.js) lädt den Provider (Karten-Tokenizer, Apple Pay, Google Pay, BNPL-Fingerprint), holt das Token und sendet die Bestellung genau einmal ab.
3. **`validate()`** ([AbstractPcpPaymentHandler](../../src/Integration/Payment/AbstractPcpPaymentHandler.php)): CSRF, Provider-Eingaben, Zugangsdaten. Gibt immer `null` zurück, damit nichts in `validation_data` gespeichert wird.
4. **`pay()`** → [PaymentOrchestrator](../../src/Integration/Payment/PaymentOrchestrator.php): legt die Transaktionszeile an (`merchant_reference = sw-<Transaktions-ID>`), holt die Transaktionssperre, verweigert eine zweite aktive Zahlung derselben Bestellung, baut Warenkorb und Kunde auf ([OrderSnapshotBuilder](../../src/Integration/Payment/OrderSnapshotBuilder.php)) und ruft `createCommerceCase` auf. Vor dem Aufruf wird der Status `creating` gespeichert. Eine eindeutige 4xx-Antwort setzt `rejected`; Timeouts und Serverfehler setzen `unknown` und lösen einen Abgleich aus, der Request wird nie blind wiederholt.
5. **Rückkehr:** PAYONE begrenzt Return-URLs auf 200 Zeichen. Das Plugin vergibt deshalb eine kurze Token-URL `/pcp/return/{token}`, die während des **Rückkehrfensters** auf die Finalize-URL von Shopware weiterleitet (`core.cart.paymentFinalizeTransactionTime`, Standard 30 Minuten).
6. **`finalize()`:** wartet bis zu 500 ms auf einen Webhook, sonst liest es den Checkout bei PAYONE. Abgelehnte Zahlungen meldet es an Shopware, das die Transaktion dann fehlschlagen lässt.
7. **Abschlussseite:** Ist der Status noch offen, fragt [pcp-status.plugin.js](../../src/Resources/app/storefront/src/pcp-status.plugin.js) `/pcp/status/{transactionId}` ab (gespeicherter Status, kein PAYONE-Aufruf pro Abfrage).

Wiederholungen: Ein neuer Versuch nach einer fehlgeschlagenen Zahlung bekommt die Händlerreferenz `sw-<id>-2`, `-3`, …

Optional (Plugin-Konfiguration „Bestellnummer als Merchant-Referenz“) ist die Händlerreferenz `<Präfix><Präfix des Verkaufskanals><Bestellnummer>`, z. B. `SHOP1-DE-10001`, mit `-2`, `-3`, … für Wiederholungen und weitere Transaktionen derselben Bestellung. Sie wird nur genutzt, wenn sie aus Buchstaben, Ziffern und `-` besteht und höchstens 32 Zeichen lang ist (PCP-Limit 40, SEPA-Mandatsreferenz 35). Passt sie in 20 Zeichen, ist sie auch die Zahlungsreferenz (`orderReference`), sonst bleiben dort die ersten 20 Zeichen der Transaktions-ID. Webhooks werden über diese Referenz nur bei exakter Übereinstimmung zugeordnet.

## Statusabgleich

[CheckoutSynchronizer](../../src/Integration/Payment/CheckoutSynchronizer.php) liest den Checkout (`GET checkout`), prüft, ob Positionen, Beträge und Währung noch zum gespeicherten Warenkorb passen ([CheckoutBinding](../../src/Integration/Payment/CheckoutBinding.php)), speichert den Snapshot und leitet den Status ab ([CheckoutSnapshot::state()](../../src/Integration/Payment/CheckoutSnapshot.php)): chargeback, refunded / refunded_partially, authorized, paid / paid_partially, cancelled, failed oder pending. PAYONEs `collectedAmount` enthält Erstattungen bereits nicht mehr.

[TransactionStateSynchronizer](../../src/Integration/Payment/TransactionStateSynchronizer.php) führt die Shopware-Transaktion mit der Aktion aus dem [Statusmapping](configuration.md#statusmapping) dorthin:

- Nur dokumentierte Übergänge der Core-Statusmaschine, höchstens vier Schritte. Umwege nur über `reopen` und `process`; über `paid` nur, wenn das Ziel eingezogenes Geld bedeutet (Erstattung, Chargeback). Eine unbezahlte Bestellung läuft nie über „bezahlt“.
- Keine Rückstufung: pending überschreibt keinen abgeschlossenen Status, authorized nicht paid oder refunded, paid nicht refunded; failed und cancelled werden nicht gegeneinander getauscht.
- Solange die Rückkehr des Kunden aussteht, überlässt das Plugin failed und cancelled Shopware.

**Auslöser eines Abgleichs:**

| Auslöser                                                       | Wann                                                                                                           |
| -------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------- |
| Rückkehr des Kunden (`finalize()`)                             | Nach der Rückleitung                                                                                           |
| Webhook                                                        | Sofort innerhalb des Webhook-Requests                                                                          |
| Scheduled Task `payone_commerce_platform.sync_payments` (60 s) | Fällige Zeilen: pending +1 min, authorized +1 h, sonst täglich; das tägliche Polling endet 30 Tage nach Anlage |
| *Status abgleichen* in der Administration                      | Manuell im PAYONE-Tab                                                                                          |

Bei Fehlern wartet der Task immer länger (`min(3600, 30 · 2^n)` Sekunden) und hört nach 48 Versuchen mit einem Fehler-Log auf; ein Webhook oder ein manueller Abgleich plant die Transaktion wieder ein.

## Webhooks

Endpunkt `POST /api/_action/payone-commerce-platform/webhook` ([WebhookController](../../src/Controller/WebhookController.php)), ohne Anmeldung an der Admin-API.

- **Signatur:** `X-GCS-KeyId` wählt den API-Schlüssel (Plugin-Konfiguration oder Profil), `X-GCS-Signature` ist das Base64-kodierte HMAC-SHA256 des unveränderten Bodys mit dem API-Secret ([WebhookSignature](../../src/Integration/Security/WebhookSignature.php)). Body ≤ 1 MiB, JSON-Tiefe ≤ 32.
- **Zuordnung:** über Checkout-, Payment-Execution-, Payment- oder Commerce-Case-ID oder die Händlerreferenz, jeweils innerhalb von Händler und Umgebung.
- **Deduplizierung:** Tabelle `payone_commerce_platform_webhook`; dieselbe Event-ID mit anderem Body wird abgewiesen (409).
- **Wirkung:** Ein Webhook **setzt nie selbst einen Zahlungsstatus**. Er markiert die Transaktion für einen Abgleich und liest sofort den Checkout bei PAYONE. Wer das API-Secret kennt, könnte Webhooks signieren; der Status kommt deshalb nur von PAYONE.
- **Antworten:** 204 verarbeitet oder ignoriert, 400/401/409/413 ungültig, 503 mit `Retry-After: 2`, wenn die Transaktion noch angelegt wird oder ein Fehler auftrat (PAYONE wiederholt).

## Aftersales

[AftersalesService](../../src/Integration/Aftersales/AftersalesService.php) führt `capture`, `refund`, `cancel` und `pause` unter der Transaktionssperre aus:

- **Idempotenz:** Jeder Vorgang hat eine UUID und einen Request-Hash (Tabelle `payone_commerce_platform_operation`). Dieselbe ID mit anderen Parametern wird abgewiesen; solange ein Vorgang ungeklärt ist, startet keine weitere finanzielle Aktion.
- **Order Management** (Standardablauf): Capture → `deliver`, Erstattung → `return`, Storno → `cancel`, vollständig oder positionsweise. Warenkörbe mit Rabattposition erlauben nur vollständige Vorgänge (Vorgabe von PAYONE).
- **Payment Execution** (nach einer BNPL-Pause oder wenn PAYONE nur das erlaubt): betragsbezogene Erstattungen bis zum eingezogenen Betrag.
- **Unklare Ergebnisse:** Ein Request wird vor dem Versand markiert. Nach einem Timeout wird er nicht wiederholt; das nächste GET bestätigt oder verwirft ihn ([OperationReconciler](../../src/Integration/Aftersales/OperationReconciler.php)).

**Automatische Aftersales** ([AftersalesSubscriber](../../src/Subscriber/AftersalesSubscriber.php), Einstellung `automaticAftersales`): Bestellung → storniert = Storno, Lieferung → versandt = Capture, Lieferung → retourniert = Erstattung. Die Aufträge landen in `payone_commerce_platform_aftersales_queue` und werden vom Sync-Task verarbeitet (5 pro Lauf, mit wachsendem Abstand, höchstens 10 Versuche). Ein Storno wartet auf einen älteren offenen Capture. Aufträge, die nicht verarbeitet werden können, enden im Status `review`; nichts holt sie automatisch heraus, die Bestellung muss im PAYONE-Tab geprüft werden.

**Click & Collect** ([PickupStateSynchronizer](../../src/Integration/Aftersales/PickupStateSynchronizer.php)): Für Versandarten in `pickupShippingMethodIds` wird der Lieferstatus aus den PAYONE-Positionsstatus übernommen. Diese Übergänge lösen keine Aftersales erneut aus.

## Routen

### Storefront

| Methode | Pfad                                                             | Zweck                                                                                          |
| ------- | ---------------------------------------------------------------- | ---------------------------------------------------------------------------------------------- |
| GET     | `/pcp/return/{token}`                                            | Kurze Return-URL, leitet während des Rückkehrfensters auf die Finalize-URL von Shopware weiter |
| GET     | `/pcp/status/{transactionId}`                                    | Zahlungsstatus für die Abschlussseite (die Bestellung muss dem Kunden gehören)                 |
| POST    | `/pcp/token`                                                     | Authentifizierungs-Token für das gehostete Kartenformular (gedrosselt)                         |
| POST    | `/pcp/apple/merchant`                                            | Apple-Pay-Merchant-Validation (gedrosselt, nur Apple-Gateway-URLs)                             |
| GET     | `/.well-known/apple-developer-merchantid-domain-association.txt` | Apple-Pay-Datei zur Domain-Verifizierung des Verkaufskanals                                    |

Die POST-Routen der Storefront verlangen den CSRF-Header `X-Pcp-Csrf`, `Sec-Fetch-Site: same-origin` und einen passenden `Origin`. Store-API-Routen gibt es nicht.

### Admin-API (`/api/_action/payone-commerce-platform/…`)

| Methode           | Pfad                                                            | ACL                                                         |
| ----------------- | --------------------------------------------------------------- | ----------------------------------------------------------- |
| POST              | `webhook`                                                       | keine (HMAC-Signatur)                                       |
| GET               | `config`                                                        | `payone_commerce_platform_payment_profile:read`             |
| POST              | `test-connection`, `test-connection/all`                        | `payone_commerce_platform_payment_profile:update`           |
| GET               | `order/{orderId}`                                               | `order:read`                                                |
| POST              | `transaction/{transactionId}/refresh`                           | `order:update`                                              |
| POST              | `transaction/{transactionId}/{action}`                          | `order:update`, `order_transaction:update`                  |
| GET, POST         | `update-check`, `update-check/notified`                         | `system.plugin_maintain`                                    |
| GET               | `webhooks`                                                      | `payone_commerce_platform_log:read`                         |
| GET, POST, DELETE | `apple-pay-certificate/{profileId}[/certificate\|/private-key]` | `payone_commerce_platform_payment_profile:read` / `:update` |

## PAYONE-API

Alle Aufrufe laufen über [ApiAudit](../../src/Integration/Logging/ApiAudit.php) (Logging) und die Gateways in [src/Core/Payone/Adapter/Sdk](../../src/Core/Payone/Adapter/Sdk). Host: PAYONE `preprod` für Test, `prod` für Live. HTTP-Client: Verbindungs-Timeout 5 s, Gesamt-Timeout 20 s, keine Weiterleitungen. [SdkResponseCompatibility](../../src/Core/Payone/Adapter/Sdk/SdkResponseCompatibility.php) entfernt leere `paymentProduct3392SpecificInput`-Objekte, die das SDK nicht verarbeiten kann.

| Operation                                      | Verwendet für                                      |
| ---------------------------------------------- | -------------------------------------------------- |
| `createCommerceCase`                           | Start einer Zahlung                                |
| `getCommerceCases`                             | Wiederfinden eines Checkouts nach unklarem Anlegen |
| `getCheckout`                                  | Jeder Statusabgleich                               |
| `getAuthenticationTokens`                      | Token für den Karten-Tokenizer, Verbindungstest    |
| Order Management `deliver`, `return`, `cancel` | Capture, Erstattung, Storno                        |
| Payment Execution `pause`, `refund`            | BNPL-Pause und betragsbezogene Erstattungen        |

[Index](index.md) · [English](../en/architecture.md)
