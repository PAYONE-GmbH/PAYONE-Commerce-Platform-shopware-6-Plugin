# Administration

Was das Plugin in der Shopware-Administration ergänzt. Die Quellen liegen in [src/Resources/app/administration/src](../../src/Resources/app/administration/src); die gebauten Dateien sind unter `src/Resources/public/administration/` eingecheckt (siehe [Release](release.md)).

## Zahlungsprofile

*Einstellungen > Plugins > PAYONE Commerce* (Modul `payone-payment_profile`, Rolle `pcp_payment_profile`).

- **Liste:** Zahlungsart, technischer Name, aktiv, Autorisierungsmethode, Verkaufskanal („Alle Verkaufskanäle“ bei globalen Profilen). Suche, Filter (Zahlungsart, Verkaufskanal, Autorisierungsmethode, aktiv), **Alle testen** und **Verbindung testen** je Profil, Anlegen, Bearbeiten in der Liste, Löschen.
- **Detail, Tab Basis:** Zahlungsart (nur `pcp_*`, nach dem Anlegen fest), Verkaufskanal (leer = alle), aktiv, Merchant-ID, Autorisierungsmethode („Erben“ zeigt den aktuell geerbten Wert), Provider-Einstellungen, Live- und Test-Zugangsdaten mit je eigenem Button **Verbindung testen**. Ein gespeichertes Secret wird nie wieder angezeigt; es lässt sich ersetzen oder auf die Plugin-Konfiguration zurücksetzen.
- **Tab Statusmapping:** die 15 Statusfelder, gruppiert nach Capture & Zahlung, Erstattung & Storno und weiteren Ereignissen. „Erben“ zeigt den geerbten Wert.
- **Tab Log:** das Plugin-Log, gefiltert nach der Zahlungsart (Rolle `pcp_log`).
- **Tab Webhooks:** die Webhook-URL und die empfangenen Webhooks zur Merchant-ID des Profils (eigene oder geerbte, Rolle `pcp_log`).
- Apple-Pay-Profile haben zusätzlich das Hochladen von Zertifikat und privatem Schlüssel.

Der Verbindungstest ruft den Authentifizierungs-Endpunkt von PAYONE mit den angegebenen oder wirksamen Zugangsdaten auf und loggt das Ergebnis mit dem Typ `configuration`.

Auf der Detailseite einer Zahlungsart (*Einstellungen > Zahlungsarten*) listet eine Karte die PAYONE-Profile dieser Zahlungsart.

## Plugin-Log

Modul `payone-commerce_platform_log`, erreichbar über das Seitenmenü des Plugins (Rolle `pcp_log`).

- **Liste:** Stufe, Nachricht, Zahlungsart, Bestellung, Typ, Umgebung, Datum. Filter nach Typ (`api_request`, `webhook`, `status_sync`, `aftersales`, `configuration`, `general`), Stufe, Umgebung, Zahlungsart und Bestellung.
- **Detail:** Metadaten, der PAYONE-Vorgang, die aufgezeichnete HTTP-Kommunikation (Request- und Response-Body, Status, Dauer) und der Kontext. Alle Daten werden vor dem Schreiben bereinigt (siehe [Daten](data.md#logs)).
- Nur lesend; Einträge werden über die Aufbewahrung `keepLogsDays` gelöscht.

## Webhooks

Modul `payone-commerce_platform_webhook`, erreichbar über das Seitenmenü des Plugins (Rolle `pcp_log`).

- **Webhook-URL** zum Kopieren, die im PAYONE-Portal als Webhook-Endpunkt einzutragen ist (für alle Verkaufskanäle und Profile gleich). Dieselbe Karte steht auch in der Plugin-Konfiguration und im Tab Webhooks jedes Zahlungsprofils.
- **Empfangene Webhooks** der letzten 30 Tage aus `payone_commerce_platform_webhook`: Empfangszeit, Ereignis, Umgebung, Merchant-ID, Event-ID; Filter nach Umgebung. Gespeichert werden nur Webhooks zu Transaktionen dieses Shops.
- Ein Hinweis zeigt den letzten wegen ungültiger Signatur abgelehnten Webhook (aus dem Plugin-Log), etwa bei falschem API-Key oder Secret.

## PAYONE-Tab in der Bestellung

Route `sw.order.detail.pcp` ([extensions/sw-order](../../src/Resources/app/administration/src/extensions/sw-order)), sichtbar mit `order.viewer`.

- Je Transaktion: Zahlungsart, Betrag, Status, Umgebung, Zahlungsablauf (`order` oder `execution`), Link zum Profil, Commerce-Case-ID und Checkout-ID.
- **Status abgleichen** liest den aktuellen Status bei PAYONE (`order:update`).
- **Capture**, **Storno** (nur im Ablauf `order`), **Erstattung**, **Pause** (nur BNPL im Status bezahlt, nach einer Warnung): mit Auswahl von Positionen und Mengen, einem Grund und bei Captures der Option „final“. Erstattungen im Ablauf `execution` sind betragsbezogen. Warenkörbe mit Rabattposition lassen sich nur vollständig bearbeiten. Diese Aktionen brauchen `order:update` und `order_transaction:update`.
- Karten mit den API- und Status-Logs der Bestellung und der Liste der manuellen und automatischen Vorgänge.

**BNPL-Pause:** Der erste Payment-Execution-Aufruf schaltet das Order Management von PAYONE für diesen Checkout dauerhaft ab; danach sind nur noch betragsbezogene Erstattungen möglich. Der Dialog weist vor der Aktion darauf hin.

## Update-Hinweis

Mit der Einstellung `updateCheck` (standardmäßig an) und dem Recht `system.plugin_maintain`:

- eine Dashboard-Karte „PAYONE Commerce Platform: Update verfügbar“ mit dem Changelog jeder neueren Version (in der Sprache der Administration, ersatzweise Englisch) und einer Update-Anleitung;
- eine einmalige Benachrichtigung je Benutzer und Version mit Link zum GitHub-Release.

Die Versionen kommen von Packagist (`payone-gmbh/pcp-shopware-6`), die Changelogs aus `changelog/<de|en>/<version>.md` im PAYONE-Repository auf GitHub. Angeboten werden nur stabile Versionen, die zur installierten Shopware-Version passen. Siehe [UpdateChecker.php](../../src/UpdateCheck/UpdateChecker.php).

[Index](index.md) · [English](../en/administration.md)
