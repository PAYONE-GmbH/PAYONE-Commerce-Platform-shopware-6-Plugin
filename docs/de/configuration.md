# Konfiguration

Das Plugin wird auf zwei Ebenen konfiguriert: in der **Plugin-Konfiguration** (Shopware-Systemkonfiguration, je Verkaufskanal) und in **Zahlungsprofilen** (eines je Zahlungsart, global oder je Verkaufskanal). Ein Profil erbt jeden Wert, den es nicht selbst setzt, aus der Plugin-Konfiguration.

## Plugin-Konfiguration

Definiert in [config.xml](../../src/Resources/config/config.xml), Konfigurationsdomäne `PayoneCommercePlatform.config`. Die Standardwerte für nicht gesetzte Schlüssel stehen in [PluginConfigDenormalizer.php](../../src/Serializer/Normalizer/PluginConfigDenormalizer.php).

### Konfiguration

| Schlüssel         | Typ     | Standard    | Wirkung                                                                                                                             |
| ----------------- | ------- | ----------- | ----------------------------------------------------------------------------------------------------------------------------------- |
| `active`          | bool    | `true`      | Plugin im Verkaufskanal aktiv. Eine Zahlung wird abgelehnt, wenn dieser Wert oder `active` des Profils false ist.                   |
| `minimumLogLevel` | Auswahl | `100` Debug | Niedrigste Monolog-Stufe, die in die Log-Tabelle des Plugins geschrieben wird.                                                      |
| `keepLogsDays`    | Auswahl | `30`        | `forever`, 30, 60, 90 oder 120 Tage. Ältere Log-Einträge löscht der tägliche Task `payone_commerce_platform.clean_log`.             |
| `updateCheck`     | bool    | `true`      | Tägliche Prüfung auf eine neuere Version (Packagist und GitHub), Anzeige in der Administration. Es werden keine Shopdaten gesendet. |

### Allgemein

| Schlüssel             | Typ     | Standard           | Wirkung                                                                                                                                   |
| --------------------- | ------- | ------------------ | ----------------------------------------------------------------------------------------------------------------------------------------- |
| `environment`         | Auswahl | `test`             | `test` oder `live`: welche Zugangsdaten für neue Zahlungen gelten und der Modus des Storefront-SDKs. Nur hier einstellbar, nie im Profil. |
| `merchantId`          | Text    | –                  | PAYONE-Merchant-ID, gemeinsam für Live und Test.                                                                                          |
| `authorizationMethod` | Auswahl | `preauthorization` | Standard für Profile: Vorautorisierung oder Autorisierung (Sale).                                                                         |

### Zugangsdaten (Live und Test)

| Schlüssel       | Typ      | Wirkung                                                        |
| --------------- | -------- | -------------------------------------------------------------- |
| `apiKey`        | Text     | API-Schlüssel für `environment = live`.                        |
| `apiSecret`     | Passwort | API-Secret für Live; zugleich der HMAC-Schlüssel der Webhooks. |
| `testApiKey`    | Text     | API-Schlüssel für `environment = test`.                        |
| `testApiSecret` | Passwort | API-Secret für Test.                                           |

Die Secrets liegen im Klartext in `system_config`. Wer das Recht `system_config:read` hat, kann sie über die Core-API lesen; der Hilfetext weist darauf hin. Profil-Secrets sind davon nicht betroffen (siehe unten).

### Statusmapping

Die Felder `status*` legen fest, welche Aktion der Shopware-Statusmaschine `order_transaction.state` ausgeführt wird, wenn PAYONE einen Status meldet:

| Feld                   | PAYONE-Status        | Standard           |
| ---------------------- | -------------------- | ------------------ |
| `statusPaid`           | `paid`               | `paid`             |
| `statusPartialCapture` | `paid_partially`     | `paid_partially`   |
| `statusRefund`         | `refunded`           | `refund`           |
| `statusPartialRefund`  | `refunded_partially` | `refund_partially` |
| `statusCancelation`    | `cancelled`          | `cancel`           |
| `statusFailed`         | `failed`             | `cancel`           |

`authorized`, `chargeback` und `pending` nutzen feste Aktionen (`authorize`, `chargeback`, `process`). Ein leerer Wert, `none` oder `do_nothing` überspringt den Übergang. Die Logik steckt in [TransactionStateSynchronizer.php](../../src/Integration/Payment/TransactionStateSynchronizer.php); siehe [Architektur](architecture.md#statusabgleich).

### Aftersales und Click & Collect

| Schlüssel                 | Typ                          | Standard | Wirkung                                                                                                                                                                                         |
| ------------------------- | ---------------------------- | -------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `automaticAftersales`     | bool                         | `true`   | Bestellung storniert → Storno, Lieferung versandt → Capture, Lieferung retourniert → Erstattung, automatisch an PAYONE gesendet. Nutzer mit nur `order_delivery:update` können so Geld bewegen. |
| `pickupShippingMethodIds` | Mehrfachauswahl Versandarten | –        | Click-&-Collect-Versandarten: Ihr Lieferstatus wird aus den PAYONE-Positionsstatus übernommen.                                                                                                  |

## Zahlungsprofile

Entität `payone_commerce_platform_payment_profile` ([PaymentProfileDefinition.php](../../src/Core/Content/PaymentProfile/PaymentProfileDefinition.php)), gepflegt in der Administration unter *Einstellungen > Plugins > PAYONE Commerce*.

- **Geltungsbereich:** `salesChannelId = NULL` ist ein globales Profil, sonst gilt das Profil für einen Verkaufskanal. Ein eindeutiger Index erlaubt je Zahlungsart ein globales Profil und ein Profil je Verkaufskanal.
- **Auflösung** ([PaymentProfileResolver.php](../../src/Service/PaymentProfileResolver.php)): Das Profil des Verkaufskanals hat Vorrang vor dem globalen. Ohne Profil ist die Zahlungsart nicht nutzbar; der Checkout zeigt das Snippet `paymentConfigurationUnavailable`. **Die Installation legt keine Profile an**, sie müssen danach angelegt werden.
- **Vererbung:** Der Wert `inherit` (Standard der meisten Felder) wird durch die Plugin-Konfiguration desselben Verkaufskanals ersetzt. `active`, `provideNarrativeText` und `extraConfig` werden nie geerbt.
- **Felder:** `active`, `authorizationMethod`, `provideNarrativeText`, `merchantId`, `apiKey`, `apiSecret`, `testApiKey`, `testApiSecret`, die 15 Statusfelder und `extraConfig` (JSON, je Provider).
- **Secrets:** Bei `apiSecret` und `testApiSecret` ist das Flag `ApiAware` entfernt: Die Admin-API kann sie schreiben, aber nie lesen. Die JSON-Serialisierung lässt sie weg, und Suchkriterien, die nach einem Secret bewerten, werden abgewiesen ([PaymentProfileSecretCriteriaSubscriber.php](../../src/Core/Content/PaymentProfile/PaymentProfileSecretCriteriaSubscriber.php)). Die Werte selbst stehen im Klartext in der Tabelle.

### Provider-Einstellungen (`extraConfig`)

| Zahlungsart (technischer Name)                                                                         | Einstellungen                                                                                                                                                                            |
| ------------------------------------------------------------------------------------------------------ | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Kreditkarte (`pcp_card`)                                                                               | `allowedCardSchemes` (Standard: visa, amex, mastercard, maestro, jcb, diners), `showCardholderName`, rund 50 Gestaltungsfelder des gehosteten Kartenformulars, Icons, `customTextConfig` |
| Apple Pay (`pcp_apple_pay`)                                                                            | `merchantIdentifier` (Pflicht), `displayName`, `domainName` (ohne Protokoll), `supportedNetworks`, `domainAssociation`; Zertifikat und privater Schlüssel werden separat hochgeladen     |
| Google Pay (`pcp_google_pay`)                                                                          | `merchantId` (Google), `merchantName`, `buttonColor`, `buttonType`                                                                                                                       |
| PayPal (`pcp_paypal_v2`)                                                                               | `addressSelectionAtPayPal`, `javaScriptSdkFlow`, `payPalMerchantId` (Live), `payLaterEnabled` |
| SEPA-Lastschrift (`pcp_debit`)                                                                         | `creditorId` (Pflicht)                                                                                                                                                                   |
| Gesicherter Rechnungskauf / gesicherte Lastschrift (`pcp_secured_invoice`, `pcp_secured_direct_debit`) | `paylaPartnerId`, `paylaMerchantId`, `bnplTermsUrl`, `bnplPrivacyUrl` (HTTPS erforderlich)                                                                                               |
| Wero (`pcp_wero`)                                                                                      | `captureTrigger` (PAYONE unterstützt für Wero noch keine Vorautorisierung), `allowedCountries` (Standard DE, BE)                                                                         |

### PayPal JavaScript SDK Flow

Mit `javaScriptSdkFlow` ersetzt der PayPal-Button (PayPal JavaScript SDK) auf der Bestellbestätigungsseite den Bestell-Button. Beim Klick wird die Bestellung angelegt, PAYONE erzeugt die PayPal-Order (`javaScriptSdkFlow: true`), und der Kunde bestätigt sie im PayPal-Fenster. Danach bestätigt der Shop die Freigabe bei PAYONE (`complete-order` mit `CONFIRM_ORDER_STATUS`) und leitet zur Abschlussseite weiter. Schließt der Kunde das PayPal-Fenster, kann er auf einer eigenen Seite (`/pcp/paypal/{token}`) erneut bezahlen.

- Der Button wird immer mit der PayPal-Client-ID von PAYONE gerendert (Test und Live fest hinterlegt).
- `payPalMerchantId`: Ihre PayPal Merchant ID für Live (13 Zeichen). Im Testmodus wird die feste Test-Merchant-ID `3QK84QGGJE5HW` verwendet. Fehlt sie im Live-Modus oder ist ungültig, wird automatisch die Weiterleitung verwendet.
- `payLaterEnabled`: zeigt zusätzlich den „Später bezahlen“-Button von PayPal (sonst wird er mit `disable-funding=paylater` ausgeblendet).
- Das SDK wird von `https://www.paypal.com/sdk/js` geladen. Wer eine Content-Security-Policy setzt, muss `*.paypal.com` (und `*.paypalobjects.com`) für `script-src`, `frame-src`, `img-src` und `connect-src` erlauben.

Hinweise zur Einrichtung je Zahlungsart (Apple-Pay-Zertifikat, Domain-Verifizierung, Google-Pay-Merchant, BNPL-URLs) stehen in [INTEGRATION.md](../../INTEGRATION.md).

### Apple-Pay-Zertifikat und -Schlüssel

Werden je Profil in der Administration hochgeladen (Routen unter `/api/_action/payone-commerce-platform/apple-pay-certificate/{profileId}`). Ablage im privaten Dateisystem von Shopware unter `payone-commerce-platform/apple-pay/<profileId>/`:

- `merchant_id.pem`: das Merchant-Identity-Zertifikat (PEM, Klartext). Abgelaufene Zertifikate werden abgewiesen.
- `merchant_id.key`: der private Schlüssel, verschlüsselt mit XChaCha20-Poly1305; der Schlüssel wird per HKDF aus `APP_SECRET` abgeleitet und an die Profil-ID gebunden. Eine Passphrase wird nur beim Hochladen verwendet und nicht gespeichert.

**Nach einer Änderung von `APP_SECRET` lässt sich der private Schlüssel nicht mehr entschlüsseln und muss neu hochgeladen werden.** Siehe [ApplePayCertificateStore.php](../../src/Provider/ApplePay/ApplePayCertificateStore.php).

## Berechtigungen

Das Plugin ergänzt zwei Rollen in der Administration ([acl/index.js](../../src/Resources/app/administration/src/acl/index.js)):

| Rolle                 | Stufen                           | Erlaubt                                                                                            |
| --------------------- | -------------------------------- | -------------------------------------------------------------------------------------------------- |
| `pcp_payment_profile` | viewer, editor, creator, deleter | Zahlungsprofile; editor umfasst auch Verbindungstests und das Hochladen des Apple-Pay-Zertifikats. |
| `pcp_log`             | viewer                           | Plugin-Log (enthält Bestell- und Kunden-viewer).                                                   |

Aktionen im PAYONE-Tab der Bestellung brauchen `order:update`; Capture, Erstattung, Storno und Pause zusätzlich `order_transaction:update`, das keine Standardrolle enthält. Der Update-Hinweis braucht `system.plugin_maintain`. Alle Admin-API-Routen stehen in [Architektur](architecture.md#routen).

[Index](index.md) · [English](../en/configuration.md)
