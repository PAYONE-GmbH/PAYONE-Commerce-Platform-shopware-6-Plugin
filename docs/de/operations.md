# Betrieb

Installation, Update und Betrieb des Plugins im Shop und was im Hintergrund laufen muss.

## Installation

Das Plugin braucht seine PHP-Abhängigkeiten über Composer im Shopware-Projekt (`payone-gmbh/pcp-serversdk-php`, `netinventors/shopware6-plugin-installer`).

- **Composer** (sobald das Paket auf Packagist ist): `composer require payone-gmbh/pcp-shopware-6`. Die gebauten Storefront- und Administration-Assets sind Teil der getaggten Version.
- **ZIP** aus dem GitHub-Release: unter *Erweiterungen > Meine Erweiterungen* hochladen oder nach `custom/plugins/PayoneCommercePlatform` entpacken. Das ZIP enthält kein PHP-`vendor`; die Abhängigkeiten oben müssen also trotzdem per Composer installiert werden.

Danach im Shopware-Projekt:

```bash
bin/console plugin:refresh
bin/console plugin:install --activate PayoneCommercePlatform
bin/console assets:install
bin/console theme:compile
bin/console cache:clear
bin/console scheduled-task:register
```

Die Installation legt die acht Zahlungsarten an und weist sie allen Verkaufskanälen zu. **Sie legt keine Zahlungsprofile an**: Für jede Zahlungsart, die angeboten werden soll, mindestens ein Profil anlegen (siehe [Konfiguration](configuration.md)), die Zahlungsarten den Verkaufskanälen zuweisen und Merchant-ID und Zugangsdaten eintragen.

## Update

```bash
bin/console plugin:refresh
bin/console plugin:update PayoneCommercePlatform
bin/console assets:install
bin/console theme:compile
bin/console cache:clear
bin/console scheduled-task:register
```

Das Update aktualisiert nur die Zahlungsarten (Namen, Handler); die Zuordnung zu Verkaufskanälen und `afterOrderEnabled` bleiben, wie der Händler sie eingestellt hat. Die Administration zeigt einen Hinweis, wenn es eine neuere Version gibt (siehe [Administration](administration.md#update-hinweis)).

## Webhook

Im PAYONE-Portal eintragen:

```text
https://<shop-domain>/api/_action/payone-commerce-platform/webhook
```

Die Signatur wird mit dem API-Secret geprüft, das zur von PAYONE gesendeten Key-ID gehört. Test und Live müssen unterschiedliche API-Schlüssel verwenden. Zugangsdaten älterer Transaktionen müssen konfiguriert bleiben, solange solche Transaktionen offen sind.

## Hintergrundverarbeitung

Das Plugin nutzt die Scheduled Tasks und die Message Queue von Shopware; beide müssen dauerhaft laufen, zum Beispiel als überwachte Dienste:

```bash
bin/console scheduled-task:run --time-limit=60
bin/console messenger:consume async low_priority --time-limit=60 --memory-limit=256M
```

Die Transportnamen hängen von der Messenger-Konfiguration des Shops ab; das Plugin definiert keinen eigenen Transport.

| Task                                     | Intervall | Zweck                                                                                            |
| ---------------------------------------- | --------- | ------------------------------------------------------------------------------------------------ |
| `payone_commerce_platform.sync_payments` | 60 s      | Verarbeitet die Aftersales-Warteschlange, dann bis zu 10 fällige Transaktionen (45 s Zeitbudget) |
| `payone_commerce_platform.clean_log`     | täglich   | Löscht Webhook-Einträge älter als 30 Tage und Log-Einträge älter als `keepLogsDays`              |
| `payone_commerce_platform.update_check`  | täglich   | Versionsprüfung (nur mit eingeschaltetem `updateCheck`)                                          |

Ohne laufenden Task-Worker werden Zahlungen ohne Rückkehr des Kunden, verzögerte Captures und automatische Aftersales nicht verarbeitet.

## Logs und Überwachung

- Plugin-Log in der Administration (Seitenmenü des Plugins, Rolle `pcp_log`) mit Filtern nach Typ, Stufe, Umgebung, Zahlungsart und Bestellung.
- Mindestens Log-Stufe Info verwenden (`minimumLogLevel` = 200 oder niedriger), um erfolgreiche API-Aufrufe und Webhooks zu sehen.
- Worauf zu achten ist:
  - `status_sync`-Fehler „PAYONE reconciliation stopped after repeated errors“: Die Transaktion wird nicht mehr abgefragt; im PAYONE-Tab der Bestellung *Status abgleichen* verwenden.
  - `aftersales`-Warnungen zu Aufträgen im Status `review`: Ein automatischer Capture, Storno oder eine Erstattung muss manuell geprüft werden.
  - `webhook`-Warnungen zu abgewiesenen Signaturen (höchstens alle 5 Minuten geloggt): falsches Secret oder falsche Key-ID.
- Ob Einträge auch in `var/log` landen, hängt von der Monolog-Konfiguration des Shops ab; bereinigt sind sie in jedem Fall.

## Häufige Aufgaben

| Aufgabe                                 | Vorgehen                                                                                             |
| --------------------------------------- | ---------------------------------------------------------------------------------------------------- |
| Zugangsdaten prüfen                     | *Verbindung testen* im Zahlungsprofil oder *Alle testen* in der Profilliste                          |
| Zahlung abgleichen                      | Bestellung → PAYONE-Tab → *Status abgleichen*                                                        |
| Manuell erfassen, erstatten, stornieren | Bestellung → PAYONE-Tab                                                                              |
| Zwischen Test und Live wechseln         | Plugin-Konfiguration `environment` je Verkaufskanal; bestehende Transaktionen behalten ihre Umgebung |
| Apple-Pay-Zertifikat erneuern           | Neues Zertifikat und neuen Schlüssel im Apple-Pay-Profil hochladen                                   |
| Nach Änderung von `APP_SECRET`          | Privaten Apple-Pay-Schlüssel neu hochladen                                                           |

[Index](index.md) · [English](../en/operations.md)
