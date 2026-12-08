# Entwicklung

Tooling, Tests, QA und CI des Plugins.

## Einrichtung

Entwickelt wird in einer Shopware-6.7-Installation (Net-Inventors-Entwicklungscontainer, Plugin unter `local-repository/` oder `custom/plugins/`). Das Dev-Tooling kommt aus dem Composer-Paket `netinventors/shopware6-taskfile`, das per [bamarni/composer-bin-plugin](https://github.com/bamarni/composer-bin-plugin) nach `dev-ops/vendor-bin/taskfile` installiert und über [Taskfile.yml](../../Taskfile.yml) genutzt wird (`task --list-all`).

- Das Taskfile braucht Version **7.1.0-rc9 oder neuer** (Pfad `dev-ops/vendor-bin`); getestet ist 7.1.0-rc12. Die Vorgabe `7.*` ohne RC-Stabilität installiert 7.0.x, deshalb explizit installieren: in `dev-ops/vendor-bin/taskfile` `composer require --dev netinventors/shopware6-taskfile:7.1.0-rc12` ausführen.
- `dev-ops/.env` (eingecheckt) und `dev-ops/.env.local` (lokal, nicht eingecheckt) enthalten die Einstellungen des Toolings, z. B. `PHP_BIN` oder abweichende Images.

## QA-Werkzeuge

ECS, Psalm, Rector, PHPUnuhi und PHPUnit laufen in den QA-Images von Net Inventors (`netinventors/qa-*` auf Docker Hub). Ihre Konfiguration ist Teil des Images; projektspezifische Anpassungen gehören nach `dev-ops/qa/<tool>.php`. Dieses Plugin hat nur [dev-ops/qa/phpunuhi.php](../../dev-ops/qa/phpunuhi.php) (Ausnahmen der Snippet-Schreibweise).

| Task                       | Werkzeug                                                         |
| -------------------------- | ---------------------------------------------------------------- |
| `task ecs:run` / `ecs:fix` | Coding-Standard                                                  |
| `task psalm:run`           | Statische Analyse (Toolchain für Shopware 6.7)                   |
| `task rector:run`          | Rector-Probelauf (Regelsatz Shopware 6.7)                        |
| `task phpunuhi:run`        | Prüfung der Snippets (Administration und Storefront)             |
| `task phpunit:run`         | PHPUnit in der Shopware-Installation (Testdatenbank `<db>_test`) |
| `task <tool>:config`       | Zeigt die wirksame Konfiguration des Images                      |

## Tests

| Suite                                        | Inhalt                                                                                                                                     |
| -------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------ |
| [tests/unit](../../tests/unit)               | Unit-Tests für Handler, Mapper, Validatoren, Sanitizer, Update-Prüfung, …                                                                  |
| [tests/structural](../../tests/structural)   | ACL-Zuordnung der Admin-Routen, Entity-Destructors, Abdeckung der PAYONE-API-Clients und -Endpunkte, SDK-Isolation                         |
| [tests/integration](../../tests/integration) | Abläufe für Zahlung, Webhook, Abgleich, Aftersales, Abholung und Logging gegen eine echte MySQL-/MariaDB-Datenbank mit PAYONE-Test-Doubles |
| [tests/storefront](../../tests/storefront)   | DOM-Tests des Storefront-JS mit dem Test-Runner von Node und Happy DOM                                                                     |

PHPUnit läuft im Image `netinventors/qa-phpunit:php8.x`. Das Plugin hat keine eigene `phpunit.xml`: Das Image erzeugt Konfiguration und Bootstrap beim Start, installiert das Plugin in die Testdatenbank und nimmt PHPUnit-Optionen wie `--testsuite unit` oder `--filter` an. Ohne Taskfile:

```bash
docker run --rm --network <Netzwerk der Datenbank> \
  -v /pfad/zu/shopware:/pfad/zu/shopware -v "$PWD:$PWD" -w "$PWD" \
  -e SHOPWARE_ROOT=/pfad/zu/shopware -e QA_PROJECT_ROOT="$PWD" -e QA_SHOPWARE_VERSION=6.7 \
  netinventors/qa-phpunit:php8.3
```

Die Integrationstests in `tests/integration` brauchen zusätzlich eine entbehrliche Datenbank, deren Name mit `pcp_test_` beginnt, und die Variablen `PCP_TEST_DB_NAME`, `PCP_TEST_DB_HOST`, `PCP_TEST_DB_PORT`, `PCP_TEST_DB_USER`, `PCP_TEST_DB_PASSWORD` (oder `PCP_TEST_DB_SOCKET`). Ohne sie werden diese Tests übersprungen.

Storefront-Tests:

```bash
npm ci --ignore-scripts --prefix tests/storefront
npm test --prefix tests/storefront
```

## Assets

Das Storefront-Bundle (`src/Resources/app/storefront/dist/`) und der Administration-Build (`src/Resources/public/administration/`) sind **eingecheckt**, weil Packagist eine Version aus dem Archiv ihres Tags installiert. Gebaut werden sie mit `shopware-cli extension build` gegen die niedrigste erlaubte Shopware-Version (6.7.0.0); der Build ist reproduzierbar. Im PAYONE-Repository baut und committet sie der Workflow *Release* zusammen mit der Version in der `composer.json` (siehe [Release](release.md)). Lokal:

```bash
docker run --rm -v "$PWD:/ext" -w /ext ghcr.io/shopware/shopware-cli:0.22.1 extension build /ext
```

Danach die `*.map`-Dateien und das Nebenprodukt `src/Storefront/` löschen und den Dateieigentümer korrigieren (der Container schreibt als root). Die Storefront hängt vom npm-Paket `pcp-client-javascript-sdk` ab ([package.json](../../src/Resources/app/storefront/package.json)); `shopware-cli` installiert es während des Builds.

## CI

| Pipeline                                                  | Auslöser                                                          | Jobs                                                                                                                                                                                                                                              |
| --------------------------------------------------------- | ----------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| GitLab ([.gitlab-ci.yml](../../.gitlab-ci.yml))           | Merge Requests, Tags                                              | Template `shopware6/deployment-base@docker/7.1`: Validierung, ECS, Psalm (PHP 8.2–8.4), Rector, PHPUnuhi, PHPUnit, Installationstests, Security Advisories; Release mit internem Tooling. Pages, Store-Upload und Store-Update sind abgeschaltet. |
| GitHub [ci.yml](../../.github/workflows/ci.yml)           | Push auf `main`, Pull Requests, manuell, Aufruf durch das Release | ECS und Psalm in den QA-Images; PHPUnit in `qa-phpunit` für PHP 8.3–8.5 mit MySQL 8.4 / MariaDB 10.11 / 11.4 in einer Shopware-6.7.16.0-Installation                                                                                              |
| GitHub [release.yml](../../.github/workflows/release.yml) | Push auf `release/X.Y.Z` (in Forks nur die Tests)                 | Prüfung von Version, Tag und Changelog, CI; nach Freigabe (Environment `release`): Commit von Assets und Version, Fast-Forward von `main`, Tag, ZIP, GitHub-Release                                                                               |

Die Tags der QA-Images sind in `ci.yml` und im GitLab-Template festgelegt; beide zusammen aktualisieren. Dependabot ([dependabot.yml](../../.github/dependabot.yml)) aktualisiert GitHub Actions und Composer-Pakete wöchentlich (nicht Shopware selbst).

## Changelog

Eine Datei je Version und Sprache: `changelog/en/<version>.md`, `changelog/de/<version>.md`. [scripts/generate-changelog.sh](../../scripts/generate-changelog.sh) erzeugt die Root-Changelogs `CHANGELOG.md` und `CHANGELOG_de-DE.md` (das Datum kommt aus den Git-Tags). Sie sind eingecheckt: Der Release-Workflow erzeugt sie in jedem Release-Commit neu, für die neue Version mit dem Release-Datum, so dass sie im Tag, im Packagist-Archiv und im ZIP stehen. Bearbeitet werden nur die Dateien in `changelog/`, nie die Root-Changelogs, [scripts/changelog-section.sh](../../scripts/changelog-section.sh) gibt den Abschnitt einer Version für die Release Notes aus.

## Konventionen

- Code-Stil: ECS-Regelsatz von Net Inventors (aus dem QA-Image); `declare(strict_types=1)` und eine Klasse je Datei.
- JSON bevorzugt über den Symfony-Serializer ([JsonSerializer](../../src/Integration/Serialization/JsonSerializer.php)). Direktes `json_encode`/`json_decode` gibt es nur in der SDK-Middleware, der Aufzeichnung der HTTP-Kommunikation, der Update-Prüfung und in Tests.
- Logs dürfen keine Secrets, Tokens oder personenbezogenen Daten enthalten; alles läuft durch den Sanitizer.
- Editor-Einstellungen: [.editorconfig](../../.editorconfig) (4 Leerzeichen, 2 für JSON).
- Merge Requests nutzen [.gitlab/merge_request_templates/default.md](../../.gitlab/merge_request_templates/default.md).

[Index](index.md) · [English](../en/development.md)
