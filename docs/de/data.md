# Daten

Tabellen, Dateien und Logs, die das Plugin schreibt, und was bei der Deinstallation mit ihnen passiert. Alle Tabellen legt die einzige Migration [Migration1785159649InitialRelease.php](../../src/Migration/Migration1785159649InitialRelease.php) an.

## Tabellen

| Tabelle                                     | Zugriff     | Inhalt                                                                                                                        |
| ------------------------------------------- | ----------- | ----------------------------------------------------------------------------------------------------------------------------- |
| `payone_commerce_platform_payment_profile`  | DAL-Entität | Zahlungsprofile (siehe [Konfiguration](configuration.md#zahlungsprofile)), einschließlich der Profil-Secrets im Klartext      |
| `payone_commerce_platform_log`              | DAL-Entität | Plugin-Log                                                                                                                    |
| `payone_commerce_platform_transaction`      | DBAL        | Eine Zeile je mit PAYONE bezahlter Shopware-Transaktion: PAYONE-IDs, Status, Snapshot, Return-Token, Abgleichsplanung, Sperre |
| `payone_commerce_platform_webhook`          | DBAL        | Verarbeitete Webhook-Ereignisse zur Deduplizierung (Event-ID, Body-Hash), 30 Tage aufbewahrt                                  |
| `payone_commerce_platform_operation`        | DBAL        | Aftersales-Vorgänge (Capture, Erstattung, Storno, Pause) mit Request-Hash und Status, für die Idempotenz                      |
| `payone_commerce_platform_aftersales_queue` | DBAL        | Aufträge der automatischen Aftersales                                                                                         |

Auf die DBAL-Tabellen wird nur über [TransactionStore](../../src/Integration/Persistence/TransactionStore.php), [OperationStore](../../src/Integration/Persistence/OperationStore.php) und [AftersalesQueueStore](../../src/Integration/Persistence/AftersalesQueueStore.php) zugegriffen.

### `payone_commerce_platform_transaction`

- Primärschlüssel `order_transaction_id`; Fremdschlüssel auf `order_transaction` mit `ON DELETE CASCADE`.
- Identität: Bestellung, Verkaufskanal, Zahlungsart, `merchant_id`, `environment`, `merchant_reference` (`sw-<Transaktions-ID>` oder optional `<Präfix><Bestellnummer>`, bei Wiederholungen mit `-2`, `-3` …).
- PAYONE-IDs: `commerce_case_id`, `checkout_id`, `payment_execution_id`, `payment_id`.
- `amount` (kleinste Währungseinheit), `currency`, `state` (`new`, `creating`, `pending`, `authorized`, `paid`, … ), `payment_flow` (`order` oder `execution`), `snapshot` (JSON des letzten PAYONE-Checkout-Stands).
- Rückkehr: `return_token`, `return_pending_until` (Ende des Rückkehrfensters).
- Abgleich: `last_webhook_at`, `next_sync_at`, `sync_attempts`.
- Sperre: `lock_owner`, `locked_until` (120 Sekunden je Transaktion).
- Eindeutige Indizes: `merchant_reference`, `(merchant_id, environment, checkout_id)`, `return_token` und die generierte Spalte `active_order_id`, die **höchstens eine aktive PAYONE-Zahlung je Bestellung** zulässt.

Betrag, Währung und Händler einer bestehenden Zeile lassen sich nicht ändern ([TransactionStore::ensure()](../../src/Integration/Persistence/TransactionStore.php)).

## Dateien

| Pfad (privates Dateisystem von Shopware)                         | Inhalt                                                                              |
| ---------------------------------------------------------------- | ----------------------------------------------------------------------------------- |
| `payone-commerce-platform/apple-pay/<profileId>/merchant_id.pem` | Apple-Pay-Merchant-Identity-Zertifikat (Klartext)                                   |
| `payone-commerce-platform/apple-pay/<profileId>/merchant_id.key` | Privater Schlüssel, verschlüsselt mit einem aus `APP_SECRET` abgeleiteten Schlüssel |

Während der Apple-Pay-Merchant-Validation werden nur für den Eigentümer lesbare Kopien `pcp-apple-*` im temporären Verzeichnis des Systems angelegt und danach gelöscht. Das Löschen eines Profils, Verkaufskanals oder einer Zahlungsart entfernt die Dateien des Profils.

Die Apple-Pay-Datei zur Domain-Verifizierung ist keine Datei: Ihr Text steht in `extraConfig` des Profils und wird unter `/.well-known/apple-developer-merchantid-domain-association.txt` ausgeliefert.

## Systemkonfiguration

| Schlüssel                            | Inhalt                                                        |
| ------------------------------------ | ------------------------------------------------------------- |
| `PayoneCommercePlatform.config.*`    | Plugin-Konfiguration, einschließlich der globalen API-Secrets |
| `PayoneCommercePlatform.updateCheck` | Letztes Ergebnis der Update-Prüfung                           |

Der Benutzer-Konfigurationsschlüssel `payone_commerce_platform.update_check` speichert je Benutzer, für welche Version der Hinweis schon angezeigt wurde.

## Logs

- Monolog-Kanal `payone_commerce_platform`. Der Handler [DatabaseHandler](../../src/Monolog/DatabaseHandler.php) des Plugins schreibt in `payone_commerce_platform_log`, gefiltert nach `minimumLogLevel` des Verkaufskanals.
- [SanitizingProcessor](../../src/Monolog/SanitizingProcessor.php) bereinigt jeden Eintrag des Kanals, bevor ein Handler ihn sieht; Datei-Logs des Shops bekommen also dieselben maskierten Daten. [SensitiveDataSanitizer](../../src/Integration/Security/SensitiveDataSanitizer.php) maskiert nach Schlüssel (Tokens, Secrets, IBAN, Kartendaten, E-Mail, Telefon, Adresse, Namen, …) und in Freitext (IBANs, Kartennummern, lange Ziffernfolgen, JWTs, E-Mail-Adressen, Return-Tokens, URL-Parameter).
- Jeder PAYONE-API-Aufruf wird mit Operation, Korrelations-ID, Dauer und der HTTP-Kommunikation geloggt (JSON-Bodys bis 1 MiB).
- Log-Typen: `api_request`, `webhook`, `status_sync`, `aftersales`, `configuration`, `general`.
- Ein Fehler beim Schreiben ins Log unterbricht nie eine Zahlung.
- Aufbewahrung: `keepLogsDays` (Standard 30 Tage); Log-Einträge werden auch mit ihrer Bestellung gelöscht.

## Deinstallation

[PayoneCommercePlatform.php](../../src/PayoneCommercePlatform.php):

| Schritt                                                             | Benutzerdaten behalten | Benutzerdaten löschen |
| ------------------------------------------------------------------- | :--------------------: | :-------------------: |
| Zahlungsarten werden deaktiviert (nicht gelöscht)                   | ja                     | ja                    |
| Tabellen transaction, webhook, operation, aftersales_queue gelöscht | –                      | ja                    |
| Tabellen payment_profile und log gelöscht                           | –                      | ja                    |
| Konfiguration und Benutzerkonfiguration der Update-Prüfung entfernt | –                      | ja                    |
| Apple-Pay-Zertifikate und -Schlüssel gelöscht                       | –                      | ja                    |

Die Migration hat keinen Schritt `updateDestructive`.

## Backups

Das Plugin hat keine eigene Backup-Funktion. Ein Shop-Backup muss die Tabellen oben und das private Dateisystem von Shopware (Apple-Pay-Dateien) enthalten. Der private Apple-Pay-Schlüssel lässt sich nur zusammen mit demselben `APP_SECRET` wiederherstellen.

[Index](index.md) · [English](../en/data.md)
