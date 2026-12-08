# PAYONE Commerce Platform – Integrationsstand

Stand: 7. Oktober 2026. Grundlage sind das hochgeladene Plugin und die PCP-Notizen einschließlich der Besprechung vom 25. August 2026. Der Stand enthält die Storefront-, Payment-, Webhook- und Aftersales-Integration samt gebauten Storefront- und Administration-Assets.

## Enthaltene Zahlungsarten

| Zahlungsart | Umsetzung |
| --- | --- |
| Kreditkarte | PAYONE Hosted Tokenizer; Verarbeitung ausschließlich mit Processing-Token. |
| Apple Pay | Normaler Checkout, Merchant Validation über den Server; Token, Netzwerk und gewählter Integrationstyp werden an PCP übergeben. |
| Google Pay | Normaler Checkout; Wallet-Token wird für PCP Base64-kodiert. |
| PayPal V2 | Redirect-Checkout, optional PayPal JavaScript SDK (Button ersetzt den Bestell-Button, Bestätigung per complete-order). |
| Wero | Redirect-Checkout als Direktverkauf, nur für die im Zahlungsprofil erlaubten Rechnungsländer (Standard DE, BE) und EUR. PAYONE unterstützt für Wero noch keine Vorautorisierung; der Capture-Trigger ist deshalb gespeichert, aber ohne Wirkung. |
| SEPA-Lastschrift | IBAN-Format und Prüfziffer, Gläubiger-ID und Mandatszustimmung werden vor dem API-Aufruf geprüft. |
| PAYONE gesicherter Rechnungskauf, 3390 | BNPL mit Fingerprinting, Geburtsdatum und Zustimmung. |
| PAYONE gesicherte Lastschrift, 3392 | BNPL zusätzlich mit Bankdaten und Mandatszustimmung. |

**Normaler Rechnungskauf:** PCP sieht keinen ungesicherten Online-Rechnungskauf vor, deshalb bietet das Plugin nur den gesicherten Rechnungskauf an.

Express-Checkout, Ratenkauf und eine Speicherung wiederverwendbarer Karten- oder Wallet-Tokens im Plugin sind entsprechend dem vereinbarten Umfang nicht enthalten. Click to Pay ist nicht Teil der PAYONE Commerce Platform und wird nicht angeboten.

## Einrichtung im Shopware-Projekt

Ziel ist Shopware 6.7. Die PHP-Abhängigkeiten müssen im bestehenden Shopware-Projekt über Composer verfügbar sein, insbesondere `payone-gmbh/pcp-serversdk-php:^1.14.0` und der bisher verwendete `netinventors/shopware6-plugin-installer:^7.1.1`. Das Release-ZIP enthält den Plugin-Code (`src`) mit den gebauten Storefront- und Administration-Assets, `composer.json`, Lizenz, Changelogs und diese Datei; Tests, PHP-`vendor` und `node_modules` sind nicht enthalten.

Den Plugin-Ordner aktualisieren und im Shopware-Projekt ausführen:

```bash
bin/console plugin:refresh
bin/console plugin:update PayoneCommercePlatform
bin/console assets:install
bin/console theme:compile
bin/console cache:clear
bin/console scheduled-task:register
```

Bei einer Erstinstallation anstelle von `plugin:update` den normalen Installations- und Aktivierungsschritt verwenden. Die neue Migration legt Transaktionszuordnung, Webhook-Deduplizierung, Aktionsjournal und Aftersales-Warteschlange an. Doppelte Zahlungsprofile im gleichen Geltungsbereich müssen vorher bereinigt werden; die Migration bricht dafür mit einer konkreten Meldung ab und löscht keine Profile.

Plugin und gewünschte Zahlungsprofile aktivieren, Zahlungsarten dem Verkaufskanal zuweisen und Merchant-ID sowie getrennte Test-/Live-Zugangsdaten eintragen. Ein Profil des Verkaufskanals hat Vorrang vor einem globalen Profil. Vorhandene Transaktionen behalten ihren ursprünglichen Merchant und ihre ursprüngliche Umgebung.

Die Umgebung wird über das Deployment gesetzt:

Die Umgebung wird in der Plugin-Konfiguration unter „Umgebung“ je Verkaufskanal ausgewählt (`test` oder `live`). Ohne gesetzten Wert gilt `test`. Die Auswahl bestimmt die Zugangsdaten für neue Zahlungen und den Modus des Storefront-SDKs. Bestehende Transaktionen behalten ihre gespeicherte Umgebung für Folgeaktionen. Live-Return-URLs benötigen HTTPS.

Zusätzliche Einstellungen:

- **Karte:** akzeptierte Schemes eintragen. Darstellung, Texte und Icons des Kartenformulars werden an den Tokenizer übergeben.
- **SEPA:** Gläubiger-ID im Zahlungsprofil eintragen. IBANs werden mit Symfonys SWIFT-Formaten und Prüfziffer validiert; die SEPA-Länderauswahl berücksichtigt die Erweiterungen um Albanien, Montenegro, Nordmazedonien, Moldau und Serbien. Die tatsächliche Annahme einer Bank/Zahlungsart richtet sich weiterhin nach dem Merchant-Vertrag.
- **BNPL:** `paylaPartnerId`, `paylaMerchantId`, `bnplTermsUrl` und `bnplPrivacyUrl` je Profil konfigurieren. Die beiden URLs benötigen HTTPS. Die Storefront fordert Geburtsdatum und Zustimmung an; bei gesicherter Lastschrift außerdem IBAN, Kontoinhaber und Mandatszustimmung. Die verwendeten Texte sind über die Shopware-Snippets anpassbar.
- **Apple Pay:** Merchant Identifier, Anzeigename, Domain ohne Protokoll und unterstützte Netzwerke im Apple-Pay-Zahlungsprofil konfigurieren und dort das Merchant-Identity-Zertifikat samt privatem Schlüssel hochladen (eine Passphrase wird nur beim Upload gebraucht und nicht gespeichert). Die Datei zur Domain-Verifizierung, die Apple beim Hinzufügen der Domain zur Merchant-ID ausgibt, wird im Profil hochgeladen. Der Shop liefert sie unter `/.well-known/apple-developer-merchantid-domain-association.txt` auf jeder Domain des Verkaufskanals aus, auch solange das Profil inaktiv ist. Die Domain muss dafür ohne Pfad auf den Verkaufskanal zeigen. Voraussetzung ist ein eigener Apple-Developer-Account mit Merchant-ID; das Payment-Processing-Zertifikat wird mit der Datei von PAYONE erstellt. Mass Enablement bietet PAYONE nicht an.
- **Google Pay:** Google Merchant ID/Name im Profil und die PCP-Merchant-ID konfigurieren; Merchant- und Domain-Freigaben müssen zur Umgebung passen.
- **Click & Collect:** die Abhol-Versandarten in `pickupShippingMethodIds` auswählen.

## Webhooks und Hintergrundverarbeitung

Webhook-Ziel im PAYONE-Portal:

```text
https://<shop-domain>/api/_action/payone-commerce-platform/webhook
```

Es handelt sich um einen POST-Endpunkt mit Signaturprüfung über `X-GCS-KeyId` und `X-GCS-Signature`. Geprüft wird Base64-kodiertes HMAC-SHA256 des unveränderten Bodys mit dem zugehörigen API-Secret. Für denselben Merchant müssen Test und Live eindeutig unterscheidbare Schlüssel verwenden. Bereits benötigte Zugangsdaten für offene ältere Vorgänge müssen verfügbar bleiben.

Nach der Rückkehr vom Zahlungsanbieter wartet das Plugin höchstens 500 ms auf einen verwertbaren Webhook und liest sonst den Status aktiv aus der API. Einzelne Payment-/Refund-Ereignisse lösen einen Abruf des gesamten Checkouts aus, damit Teilvorgänge nicht mit dem Gesamtergebnis verwechselt werden. Webhooks werden zusätzlich über Payment-ID und Merchant-Referenz zugeordnet, wenn Case-/Checkout-IDs fehlen.

Der Scheduled Task `payone_commerce_platform.sync_payments` hat ein Intervall von 60 Sekunden. Shopwares Scheduled-Task-Runner und Message-Queue-Consumer müssen regulär laufen, beispielsweise als überwachte Dienste:

```bash
bin/console scheduled-task:run --time-limit=60
bin/console messenger:consume async low_priority --time-limit=60 --memory-limit=256M
```

Die Transportnamen müssen zur eigenen Shopware-Konfiguration passen. Der Worker verarbeitet begrenzte Batches mit Zeitbudget und Backoff. Offene/autorisierte Zahlungen bleiben zur Nachprüfung eingeplant. Für geklärte Vorgänge endet das tägliche Sicherheitspolling nach 30 Tagen ab Anlage; spätere signierte Webhooks und Aftersales-Ereignisse stoßen erneut einen Abgleich an. Die Finish-Seite liest einen zwischengespeicherten Status und löst keine zusätzlichen PSP-Aufrufe pro Browser-Poll aus.

## Aftersales und Bestelltab

Der neue PAYONE-Bestelltab zeigt Merchant-/Checkout-Zuordnung, Status, Zahlungsprofil, Aktionsjournal und automatische Vorgänge. Berechtigte Benutzer können den Status abgleichen und Captures, Stornos, Retouren/Refunds sowie die BNPL-Pause auslösen. Schreibende Aktionen benötigen Bestell- und Transaktions-Schreibrechte.

Bei aktiviertem `automaticAftersales` werden vollständiger Versand, vollständige Retoure und Bestellstorno in eine dauerhafte Warteschlange übernommen. Mehrere Lieferungen werden über ihre Positionsmengen zugeordnet. Shopware-Status `shipped_partially` bzw. `returned_partially` enthält allein keine verlässlichen Einzelmengen; solche Teilaktionen werden im PAYONE-Tab mit expliziten Mengen ausgeführt. Bereits abgelehnte/stornierte Zahlungsversuche werden dabei nicht automatisch erneut bearbeitet.

Ohne Mengenauswahl werden alle noch zulässigen Positionen verarbeitet. Vollständige Warenkorb-Aktionen verwenden `FULL` ohne Positionsliste. Bei einem finalen Teil-Capture werden verbleibende unversandte Mengen entsprechend der API storniert.

**Rabatt-Warenkörbe:** PCP erlaubt bei Positionen vom Typ `DISCOUNT` nur vollständige Captures, Stornos und Retouren. Teilaktionen werden dafür vor dem finanziellen POST abgewiesen und im Dialog nicht angeboten. Das gilt auch für als Rabatt modellierte negative Rundungskorrekturen. Die Zuordnung der Shopware- zu den PCP-Positions-IDs und der Produkttyp bleiben nach späteren GET-Aufrufen und Timeout-Recovery erhalten.

**BNPL-Pause:** Nur vollständig erfasste, ausgelieferte BNPL-Vorgänge können pausiert werden. Die Bestätigung weist ausdrücklich darauf hin, dass PAYONE durch den ersten Payment-Execution-Aufruf das Order Management für diesen Checkout dauerhaft deaktiviert. Danach erfolgen Refunds betragsbezogen über Payment Execution. PCP-Positionsstatus werden durch diese Betrags-Refunds nicht fortgeschrieben. Auch ein entsprechender Wechsel im Commerce Portal wird beim Abgleich erkannt.

Bei Click & Collect werden Abhol-/Retourenstatus ausgewählter Abhol-Versandarten aus den tatsächlichen PCP-Positionsstatus übernommen. Ein bezahlter Checkout allein markiert keine Abholung. Ein eigener Kontextmarker verhindert, dass diese übernommenen Zustandsänderungen erneut einen Capture/Refund auslösen. Portaländerungen werden über Webhook plus Hintergrundabgleich bzw. über den manuellen Statusabgleich übernommen.

Nachträgliche Änderungen an Adressen, Positionen und Beträgen im Shopware-Admin werden nicht automatisch an einen bestehenden PCP-Checkout gesendet. Buy in Store / Return Online ist nicht implementiert.

## Fehlerbehandlung, Sicherheit und Logs

Ein finanzieller POST wird vor dem Versand dauerhaft markiert. Nach einem Timeout oder unklaren Ergebnis wird er nicht blind wiederholt. Die Wiederaufnahme liest den Vorgang über seine Referenz und bestätigt Aktionen anhand des Checkouts. Ein eindeutiges 4xx-Ergebnis wird von Netzwerkfehlern, 408/409/429 und unklaren Serverfehlern unterschieden.

Pro Transaktion schützen zeitlich begrenzte Datenbanksperren die Verarbeitung. Ein zusätzlicher eindeutiger Index verhindert gleichzeitig laufende PCP-Zahlungen für dieselbe Bestellung. Aktions-IDs und Request-Hashes schützen Captures/Refunds vor Wiederholung mit veränderten Parametern. Unklare Aktionen blockieren weitere finanzielle Aktionen bis zur Bestätigung; nach wiederholten Problemen steht der automatische Vorgang auf `review`. Dann ist der tatsächliche Provider-Status im Bestelltab/Portal zu prüfen, statt einen neuen Geldvorgang anzulegen.

PCP `collectedAmount` ist bereits um Erstattungen reduziert. Deshalb werden Refunds und Chargebacks nicht noch einmal davon abgezogen. Eine Erstattung über 50 % bleibt eine Teilerstattung, solange noch ein eingezogener Restbetrag vorhanden ist. Eine bereits bekannte Zahlung oder Rückbuchung wird bei einem API-Ausfall nicht durch einen pauschalen Shopware-Fehlerstatus ersetzt.

Weitere Maßnahmen sind session-/verkaufskanal-/zahlungsartgebundene CSRF-Prüfung, Herkunftsprüfung, Authentifizierung und Eigentumsprüfung für den Storefront-Status sowie ACLs und Mengen-/Betragsgrenzen für Administration-Aktionen. Apple-Merchant-Validation akzeptiert nur die vorgesehenen Apple-Gateways, ohne Redirects und mit TLS-Prüfung. SDK-Aufrufe haben ein Verbindungs-Timeout von 5 s und ein Gesamt-Timeout von 20 s; Apple-Validation 5/15 s.

Processing-/Wallet-Tokens, IBAN, Geburtstag und Kundendaten werden nicht in den neuen Transaktions-/Webhook-/Aktionsprotokollen gespeichert. Das Ergebnis von Payment-`validate()` bleibt ausdrücklich `null`, weil Shopware es sonst in `validation_data` serialisieren würde. Der generische Formular-Preserver wird für das PCP-Checkout-Formular deaktiviert. API-Zugangsdaten gehören weiterhin in die dafür vorgesehenen administrativen Konfigurationsfelder.

Logs enthalten Vorgangstyp, IDs, Umgebung, Korrelation und API-Laufzeit. Credentials, Tokens, Bank-/Kartendaten, Personenfelder, freie Retourengründe und Exception-Nachrichten werden aus den protokollierten Daten entfernt. Ein Datenbank-Logging-Fehler unterbricht den Zahlungsablauf nicht. Im bestehenden Logbereich gibt es Filter für `api_request`, `webhook`, `status_sync`, `aftersales` und `configuration`. Für erfolgreiche Aufrufe/Webhooks mindestens Log-Level Info wählen; Aufbewahrung wird über die bestehende Log-Einstellung und den bereinigten Cleanup-Task gesteuert.

## Verifikation und Abnahme

### Lesbarkeit und Fixer-Kompatibilität, 7. Oktober 2026

69 neue oder geänderte PHP-Dateien wurden lesbar formatiert: einzelne Imports statt gruppierter `use`-Deklarationen, ausgeschriebene Kontrollblöcke, mehrzeilige Konstruktoren und lange Aufrufe sowie Leerzeilen zwischen Methoden. Zwischen `declare(strict_types=1);` und `namespace` steht jeweils eine Leerzeile.

Der gemeldete Absturz des `StringableInterfaceFixer` ließ sich mit den gruppierten Imports reproduzieren. Nach deren Auflösung läuft derselbe Fixer über alle 261 PHP-Dateien ohne Fehler oder Änderungsvorschläge. Lokal verwendet wurden PHP CS Fixer 3.95.23 und die Custom Fixers 3.35.1. Eine zusätzliche Stilprüfung auf Grundlage von PSR-12 und den genannten Formatierungsregeln besteht ebenfalls.

Die aufgelösten PHP-Syntaxbäume aller 69 Dateien stimmen vor und nach der Formatierung überein. Die vollständige PHP-Testsuite wurde danach erneut erfolgreich ausgeführt: 102 Tests, 458 Assertions, keine Fehler oder übersprungenen Tests. Die vollständige firmeneigene ECS-/Psalm-Konfiguration war im hochgeladenen Plugin nicht enthalten; ein erfolgreicher Lauf mit genau dieser Konfiguration wird deshalb hier nicht behauptet.

`PayoneCommercePlatform-readability.patch` enthält ausschließlich diese Lesbarkeitskorrektur und den aktualisierten Integrationsbericht. Seine Grundlage ist das am 6. Oktober gelieferte `PayoneCommercePlatform-integration.zip`. Im Plugin-Verzeichnis dieses Stands zunächst mit `git apply --check /pfad/zu/PayoneCommercePlatform-readability.patch` prüfen. Der gesamte Integrationspatch wird ebenfalls mit dem korrigierten Stand aktualisiert und bezieht sich weiterhin auf das ursprüngliche Upload-Archiv.

### Fortsetzung: Psalm und Symfony-Serializer

Der am 7. Oktober abgebrochene Run wurde auf seinem erhaltenen Workspace fortgesetzt. Vor Änderungen wurde der Stand mit dem zuletzt ausgelieferten ZIP verglichen: 50 Dateien waren bereits geändert oder ergänzt. Auch die Wallet-Umstellung und ein erfolgreicher Lauf der bisherigen 102 Tests waren gespeichert.

- JSON-Verarbeitung über Symfony Serializer/Decoder; keine direkten `json_encode()`- oder `json_decode()`-Aufrufe in `src` und `tests`.
- Vorhandene Typen für Datenbankeinträge, Checkout-Snapshots, Webhooks und Aftersales wurden beibehalten und vervollständigt. Die verbleibenden Befunde betrafen unter anderem Typ-Importe, optionale Felder, Datenbankwerte und die Zuordnung konkreter Requests zu ihren verzögert ausgeführten Gateway-Aufrufen.
- Zehn zusätzliche Serializer-Testfälle sichern Array-Schlüssel, Integer-Beträge, die JSON-Darstellung für bestehende Vorgangs-Hashes, verschachtelte Apple-Pay-Header, ungültige Dokumente und Rekursionstiefe ab.
- **Psalm 6.18.0, Ziel-PHP 8.2: 0 Fehler im lokalen Lauf.** Die beiden bestehenden Deprecation-Hinweise auf `EntityDefinition::__construct()` bleiben Hinweise. Es wurde keine neue Fehler-Baseline angelegt und kein Plugin-Code durch zusätzliche Suppressions ausgeblendet.
- Style-Prüfung der 53 geänderten PHP-Dateien ohne weitere Änderungsvorschläge; der zuvor abstürzende `StringableInterfaceFixer` 3.35.1 läuft über alle 271 PHP-Dateien ohne Fehler oder Änderungsvorschläge. Die Leerzeile zwischen `declare` und `namespace` ist durchgängig vorhanden. Die Lesbarkeitsformatierung wurde über den aufgelösten PHP-AST abgesichert.

Die lokale Psalm-Konfiguration verwendet die bestehenden Net-Inventors-Regeln für Framework-Eigenschaften und Deprecation-Hinweise. Die lazy initialisierte Symfony-Clock-Trait-Eigenschaft wird dabei ebenfalls als Framework-Fall behandelt. Die privaten Net-Inventors-Psalm-Plugins/Stubs und das vollständige projektinterne ECS-Set waren bei diesem Lauf nicht installiert. Inzwischen prüft die CI (GitHub Actions und GitLab CI) ECS und Psalm mit genau dieser Konfiguration: Sie ist Teil der QA-Images `netinventors/qa-ecs` und `netinventors/qa-psalm`, projektspezifische Abweichungen liegen in `dev-ops/qa/`.

`PayoneCommercePlatform-psalm-serializer.patch` bezieht sich auf das zuletzt ausgelieferte, bereits lesbar formatierte Integrations-ZIP vom 7. Oktober. Im Plugin-Verzeichnis dieses Stands mit `git apply --check /pfad/zu/PayoneCommercePlatform-psalm-serializer.patch` prüfen und anschließend anwenden. Der aktualisierte vollständige Integrationspatch bezieht sich weiterhin auf das ursprüngliche Upload-Archiv.

### Integrationsprüfungen

Getestet mit PHP 8.3.6, Shopware 6.7.14.2, PAYONE Server SDK 1.14.0, MariaDB 10.11.14, PHPUnit 11.5.57 und Node 24.19.0. Der Client-SDK-Stand ist exakt 1.4.0.

- **112 PHP-Tests, 472 Assertions, keine Fehler oder übersprungenen Tests.** Darunter echte MariaDB-Migrationen/Constraints, Sperren, Webhook-Deduplizierung, Timeout-Recovery, Teilretouren, Capture-Journal, Rabattregeln, ursprüngliche Wallet-Währung, Click & Collect und bereinigte Datenbank-Logs.
- **9 Storefront-DOM-Tests erfolgreich.** Tokenizer-/Checkout-Trennung, doppelte Callbacks/Submits, erneute Zustimmungsprüfung, Tokenbereinigung, Apple-Pay-Fehler und CTP-Konfiguration sind abgedeckt.
- PHP-Syntax geprüft für 271 Dateien; JSON und XML validiert. Symfony-Integration-Container inklusive aller acht Handler kompiliert; bestehende Wrapper-/DTO-/Endpoint-Strukturtests bestehen.
- Storefront-Webpack und Administration-Vite erfolgreich gebaut. Ausgelieferte Assets enthalten keine Sourcemaps.

Die Integrationstests verwenden Shopware-Klassen, den echten Server SDK und eine isolierte MariaDB mit den benötigten Shopware-Tabellen. PAYONE-Gateway-Aufrufe und die StateMachineRegistry sind kontrollierte Test-Doubles. Die DOM-Tests verwenden Happy DOM und einen SDK-Test-Double. Ein vollständiger Shopware-Kernel mit realen Browser-/PSP-Zahlungen wurde hier nicht betrieben.

Die PHP-Tests laufen im QA-Image `netinventors/qa-phpunit` (Docker Hub, ein Tag je PHP-Version, z. B. `php8.3`). Sie brauchen eine Shopware-6.7-Installation mit Datenbank, in der das Plugin per Composer installiert ist. Das Plugin bringt keine eigene `phpunit.xml` mit: Das Image erzeugt Konfiguration und Bootstrap beim Start, legt die Test-Datenbank `<Datenbank>_test` an und installiert und aktiviert dort das Plugin. Die Datenbank der Installation selbst bleibt unverändert. In der Net-Inventors-Entwicklungsumgebung genügt `task phpunit:run`. Ohne Taskfile, im Plugin-Verzeichnis:

```bash
docker run --rm --network <Netzwerk der Datenbank> \
  -v /pfad/zu/shopware:/pfad/zu/shopware -v "$PWD:$PWD" -w "$PWD" \
  -e SHOPWARE_ROOT=/pfad/zu/shopware -e QA_PROJECT_ROOT="$PWD" -e QA_SHOPWARE_VERSION=6.7 \
  netinventors/qa-phpunit:php8.3
npm ci --ignore-scripts --prefix tests/storefront
npm test --prefix tests/storefront
```

Die Pfade werden unverändert eingehängt, damit die Symlinks der Composer-Installation gültig bleiben. Datenbankzugang und Einstellungen kommen aus den `.env`-Dateien der Installation. PHPUnit-Optionen wie `--testsuite unit` oder `--filter …` werden an den Aufruf angehängt; `--configuration` und `--bootstrap` weist das Image ab.

Für die Datenbanktests unter `tests/integration` zusätzlich eine separate, entbehrliche Datenbank mit Präfix `pcp_test_` anlegen und `PCP_TEST_DB_NAME`, `PCP_TEST_DB_HOST`, `PCP_TEST_DB_PORT`, `PCP_TEST_DB_USER`, `PCP_TEST_DB_PASSWORD` setzen (mit `-e` an `docker run`); alternativ `PCP_TEST_DB_SOCKET`. Diese Tests bauen ihre Tabellen neu auf. Ohne diese Variablen werden die Datenbanktests übersprungen; im oben berichteten Lauf waren sie aktiv.

**Noch offen ist die Abnahme im PAYONE-Sandboxkonto mit dem tatsächlichen Merchant-Onboarding:** alle aktivierten Zahlungsarten einschließlich 3DS, Wallet-Geräten und CTP; BNPL-Zustimmungen/Fingerprinting; Gutschein- und Rundungsbeträge; Teil-Capture/Teilretoure ohne Rabatt und vollständige Vorgänge mit Rabatt; Pause/Execution-Refund; signierte Portal-Webhooks und Abholung im vollständigen Shopware-Shop. Es lagen keine Sandbox-Zugangsdaten oder Wallet-Zertifikate vor. Lokale Tests und Builds ersetzen diese Provider-Abnahme nicht.

## Provider hinzufügen oder entfernen

Alles, was zu einem Provider gehört, liegt in `src/Provider/<Provider>/`:

- `PaymentMethod/`: Definition der Zahlungsart (UUID, technischer Name, Übersetzungen, Default-Config, Config-Klasse, Fähigkeiten wie `pausable`).
- `PaymentHandler/`: Shopware-Handler, abgeleitet von `AbstractPcpPaymentHandler`. Er deklariert die Formularfelder (`inputFields()`), prüft sie (`validateInput()`), baut die PAYONE-Zahlungsart (`buildPaymentMethod()`), liefert die öffentlichen Storefront-Optionen (`storefrontOptions()`) und nennt seine Twig-Partials für das Zahlungsformular und den Bestell-Button (`storefrontFormTemplates()`, `storefrontSubmitTemplate()`). Die Partials liegen unter `Resources/views/storefront/component/payment/provider/<provider>/`.
- `Struct/` und `Serializer/`: typisierte Profil-Config und ihr Denormalizer (`PcpExtraConfigDenormalizerInterface`).
- Optional `Subscriber/`, `Controller/` und weitere Services des Providers.

Die Services eines Providers registriert `Resources/config/services/provider.php` automatisch nach Typ, die Routen kommen über `routes.xml`. Für einen neuen Provider reichen der Ordner, ein Eintrag in `Resources/config/payment_methods.php` und, falls er Browser-Code braucht, ein Eintrag in der `PROVIDERS`-Map von `pcp-payment.plugin.js`. Im Admin braucht die Zahlungsart noch die Bezeichnung `pcpAdmin.paymentMethods.<technischer Name>` in den Snippets und, falls sie Einstellungen hat, die Komponente `payone-commerce-platform-<name>-extra-config`. Zum Entfernen werden diese Stellen wieder gelöscht. UUIDs und technische Namen bestehender Zahlungsarten dürfen sich nicht ändern, weil sie in der Datenbank stehen.

## Quellen und Einstiegspunkte

Projektentscheidungen: [Allgemeine PCP-Notizen](https://app.clickup.com/90151222202/v/dc/2kypwyxu-21815), [Besprechungsnotizen mit BNPL](https://app.clickup.com/90151222202/v/dc/2kypwyxu-23655/2kypwyxu-23235).

API-Vertrag: [PCP-Dokumentation](https://docs.commerce.payone.com/docs/), [API-Referenz](https://docs.commerce.payone.com/api-reference), [Webhook-Referenz](https://docs.commerce.payone.com/webhook-api-reference), [PAYONE PHP SDK](https://github.com/PAYONE-GmbH/PCP-ServerSDK-php), [EPC-SEPA-Geltungsbereich](https://www.europeanpaymentscouncil.eu/about-sepa).

Einstieg in den Code: `src/Integration/Payment/PaymentOrchestrator.php`, `src/Integration/Webhook/WebhookProcessor.php`, `src/Integration/Aftersales/AftersalesService.php`, `src/Integration/Aftersales/AftersalesQueue.php`, `src/Resources/app/storefront/src/pcp-payment.plugin.js` und `src/Resources/app/administration/src/extensions/sw-order/`.

Der zusätzliche Patch bezieht sich auf das tatsächlich hochgeladene Archiv, einschließlich geänderter Lockdatei und gebauter Assets. Vor Anwendung im ursprünglichen Plugin-Verzeichnis mit `git apply --check /pfad/zu/PayoneCommercePlatform-integration.patch` prüfen. Die Plugin-Version bleibt beim gelieferten Entwicklungsstand `7.0.0`; es wurde keine Veröffentlichung oder Änderung in einem Live-Shop vorgenommen.
