# Ein Release erstellen

Schritt-für-Schritt-Anleitung für ein Release des Plugins. An einem Release sind zwei Seiten beteiligt:

- **Net Inventors** entwickelt in GitLab (`shopware6/plugins/PayoneCommercePlatform`, Branch `7.0`), bereitet das Release vor und stellt es als Pull Request im PAYONE-Repository ein.
- **PAYONE** mergt den Pull Request und veröffentlicht das Release. Das Release selbst erstellt **ausschließlich das PAYONE-Repository** auf GitHub mit seinem Workflow *Release* ([release.yml](../../.github/workflows/release.yml)).

| Abschnitt                                                                         | Wer           | Schritte |
| --------------------------------------------------------------------------------- | ------------- | -------- |
| [Einmalige Einrichtung](#einmalige-einrichtung)                                   | PAYONE        | A, B     |
| [Release vorbereiten](#net-inventors-release-vorbereiten)                         | Net Inventors | 1 bis 5  |
| [Release veröffentlichen](#payone-release-veröffentlichen)                        | PAYONE        | 6 bis 10 |
| [Release nach GitLab zurückholen](#net-inventors-release-nach-gitlab-zurückholen) | Net Inventors | 11       |

`X.Y.Z` steht für die neue Version, z. B. `7.0.1`; ein Pre-Release ist z. B. `7.0.1-rc1`.

## Was automatisch passiert und was nicht

| Was                                                                    | Wer                                           |
| ---------------------------------------------------------------------- | --------------------------------------------- |
| Changelog-Einträge in `changelog/en/X.Y.Z.md`, `changelog/de/X.Y.Z.md` | Net Inventors, per Merge Request in GitLab    |
| `INTEGRATION.md` bei geänderter Einrichtung                            | Net Inventors, per Merge Request in GitLab    |
| Pull Request `release/X.Y.Z` → `main` im PAYONE-Repository             | Net Inventors                                 |
| Pull Request mergen, Branch `release/X.Y.Z` anlegen, Release freigeben | PAYONE                                        |
| `"version"` in der `composer.json`                                     | Workflow, aus dem Branchnamen `release/X.Y.Z` |
| Storefront- und Administration-Assets                                  | Workflow, mit `shopware-cli`                  |
| `CHANGELOG.md` und `CHANGELOG_de-DE.md` im Wurzelverzeichnis           | Workflow, aus den Dateien in `changelog/`     |
| Release-Commit, `main`, Tag, ZIP, GitHub-Release                       | Workflow                                      |

**Nie von Hand ändern:** die Version in der `composer.json`, die gebauten Assets und die beiden Root-Changelogs. **Nie von Hand anlegen:** Tags.

## Einmalige Einrichtung

Für PAYONE, nur vor dem ersten Release nötig. Alle Klickpfade beziehen sich auf das PAYONE-Repository auf github.com.

### A. Environment `release` anlegen (Freigabe)

1. *Settings* → links *Environments* → **New environment**.
2. Name `release` → **Configure environment**.
3. **Required reviewers** anhaken, die Personen oder Teams eintragen, die Releases freigeben dürfen. Optional *Prevent self-review* anhaken.
4. **Save protection rules**.
5. Unter *Deployment branches and tags* **Selected branches and tags** wählen → **Add deployment branch or tag rule** → Typ *Branch*, Muster `release/*` → **Add rule**.

**Ohne Required reviewers gibt es keinen Freigabeschritt**: GitHub führt das Veröffentlichen dann direkt nach den Tests aus.

### B. Actions und Schutzregeln prüfen

1. *Settings* → *Actions* → *General*: Actions müssen erlaubt sein (*Allow all actions and reusable workflows*). Sind nur ausgewählte Actions erlaubt, brauchen die Workflows die GitHub-eigenen Actions und `shivammathur/setup-php`.
2. *Settings* → *Rules* → *Rulesets* (bzw. *Branches* bei klassischem Branch-Schutz): Sind `main` oder Tags geschützt, muss der Workflow trotzdem pushen dürfen. Im Ruleset unter *Bypass list* → **Add bypass** → **GitHub Actions** eintragen und speichern. Der Workflow spult `main` vor und legt den Tag an.

Net Inventors braucht keine Schreibrechte auf das PAYONE-Repository.

## Net Inventors: Release vorbereiten

Beispielnamen der Remotes in den Befehlen:

| Remote                | Repository                                                           | Rolle                                  |
| --------------------- | -------------------------------------------------------------------- | -------------------------------------- |
| `netinventors-gitlab` | `gitlab.netinventors.de/shopware6/plugins/PayoneCommercePlatform`    | Entwicklung, Merge Requests            |
| `netinventors-github` | `github.com/NetInventors/PAYONE-Commerce-Platform-shopware-6-Plugin` | Release-Branches für die Pull Requests |
| `upstream`            | `github.com/PAYONE-GmbH/PAYONE-Commerce-Platform-shopware-6-Plugin`  | `main`, Tags, Releases (nur lesend)    |

### Schritt 1: Version festlegen

SemVer `X.Y.Z`, für Vorabversionen mit Zusatz, z. B. `X.Y.Z-rc1`. Versionen mit Bindestrich erscheinen auf GitHub als Pre-Release. Eine einmal veröffentlichte Version lässt sich nicht erneut veröffentlichen.

### Schritt 2: Changelog und Doku in GitLab

In einem Feature-Branch mit Merge Request nach `7.0`:

- `changelog/en/X.Y.Z.md` und `changelog/de/X.Y.Z.md` anlegen, je Änderung ein Eintrag mit Ticket-ID:

  ```markdown
  # X.Y.Z

  - [#<ticket-id>] Kurze Beschreibung der Änderung
  ```

  Ein Pre-Release `X.Y.Z-rc1` nutzt die Dateien von `X.Y.Z`; dafür keine eigenen Dateien anlegen.
- `INTEGRATION.md` anpassen, wenn sich Einrichtung, Konfiguration oder Verhalten geändert haben.
- Merge Request mergen, sobald die GitLab-Pipeline grün ist.

### Schritt 3: Stand prüfen

```bash
git fetch --multiple netinventors-gitlab upstream
git merge-base --is-ancestor upstream/main netinventors-gitlab/7.0 && echo "ok: main ist enthalten"
git ls-remote --tags upstream "X.Y.Z"    # darf nichts ausgeben
```

Fehlt `main` in `7.0`, zuerst Schritt 11 des letzten Releases nachholen.

### Schritt 4: Release-Branch in den Fork pushen

```bash
git push netinventors-github netinventors-gitlab/7.0:refs/heads/release/X.Y.Z
```

Im Fork startet damit der Workflow *Release*, führt dort aber nur die Tests aus ([ci.yml](../../.github/workflows/ci.yml): ECS, Psalm und PHPUnit für PHP 8.3 bis 8.5). Alle anderen Jobs werden im Fork übersprungen. Den Lauf unter *Actions* im Fork abwarten; er muss grün sein.

Schlägt ein Test fehl, in GitLab korrigieren (Schritt 2) und den Branch erneut pushen: `git push -f netinventors-github netinventors-gitlab/7.0:refs/heads/release/X.Y.Z`.

### Schritt 5: Pull Request bei PAYONE stellen

1. Im PAYONE-Repository *Pull requests* → **New pull request** → **compare across forks**.
2. *base*: `PAYONE-GmbH/…`, Branch `main`. *head*: `NetInventors/…`, Branch `release/X.Y.Z`.
3. Titel `Release X.Y.Z`, in die Beschreibung die Changelog-Einträge der Version.
4. **Create pull request** und PAYONE Bescheid geben.

Ein korrigierter Push auf `release/X.Y.Z` im Fork (Schritt 4) aktualisiert den Pull Request, solange er nicht gemergt ist.

## PAYONE: Release veröffentlichen

Alle Klickpfade beziehen sich auf das PAYONE-Repository auf github.com.

### Schritt 6: Pull Request mergen

1. *Pull requests* → den Pull Request `Release X.Y.Z` öffnen. Die Tests laufen dort noch einmal; kommt der Pull Request aus einem Fork, fragt GitHub eventuell vorher nach **Approve and run**.
2. Unten beim Merge-Button auf den **Pfeil ▾** klicken und **Create a merge commit** wählen. **Nicht** *Squash and merge* und **nicht** *Rebase and merge*: Beide erzeugen neue Commits, und die Historie passt danach nicht mehr zum Entwicklungs-Repository.
3. **Merge pull request** → **Confirm merge**.

Das Mergen allein veröffentlicht noch nichts.

### Schritt 7: Branch `release/X.Y.Z` anlegen

1. *Code* → auf die Branch-Auswahl klicken (dort steht `main`).
2. In das Suchfeld `release/X.Y.Z` eintippen, mit der Version aus dem Titel des Pull Requests.
3. **Create branch release/X.Y.Z from main** klicken.

Damit startet der Workflow *Release*. Ohne Freigabe laufen nur diese beiden Jobs, parallel; sie ändern nichts im Repository:

1. **Check release:** Version aus dem Branchnamen ist SemVer, der Tag ist noch frei, `main` ist im Branch enthalten, `changelog/en/X.Y.Z.md` und `changelog/de/X.Y.Z.md` haben Inhalt.
2. **Test / …:** die CI: ECS, Psalm und PHPUnit für PHP 8.3 bis 8.5.

### Schritt 8: Lauf beobachten

1. Oben auf **Actions** klicken → links den Workflow **Release** wählen.
2. Den obersten Lauf mit dem Branch `release/X.Y.Z` öffnen. Die Übersicht zeigt die Jobs als Graph: *Check release* und *Test* nebeneinander, danach *Commit, tag and push* → *Build plugin ZIP* → *Create release*.
3. Ein Klick auf einen Job zeigt dessen Log.

Schlägt *Check release* oder ein Test fehl, wurde nichts getaggt oder veröffentlicht. Net Inventors Bescheid geben; siehe [Fehlerbehebung](#fehlerbehebung).

### Schritt 9: Freigeben

Sind Check und Tests grün, steht im Lauf der Hinweis *This workflow is waiting for review* und der Job *Commit, tag and push* wartet.

1. **Review deployments** klicken.
2. Das Environment **release** anhaken, optional einen Kommentar eingeben.
3. **Approve and deploy** klicken. (Mit **Reject** wird das Release abgebrochen.)

Nach der Freigabe läuft der Rest automatisch:

**Commit, tag and push**

1. Prüft, ob `release/X.Y.Z` noch auf dem getesteten Commit steht und der Tag weiter frei ist.
2. **Baut die Assets:** `shopware-cli extension build` (Image `ghcr.io/shopware/shopware-cli:0.22.1`) gegen die niedrigste erlaubte Shopware-Version 6.7.0.0. Ergebnis: das Storefront-Bundle unter `src/Resources/app/storefront/dist/` (webpack, inklusive PAYONE-Client-SDK) und der Administration-Build unter `src/Resources/public/administration/` (Vite). Sourcemaps und das Nebenprodukt `src/Storefront/` werden gelöscht. Der Build ist reproduzierbar; unveränderte Quellen ergeben identische Dateien.
3. **Setzt die Version:** `"version": "X.Y.Z"` in der `composer.json`, sonst bleibt die Datei unverändert.
4. **Erzeugt die Changelogs:** `CHANGELOG.md` und `CHANGELOG_de-DE.md` aus allen Dateien in `changelog/`, neueste Version zuerst; die neue Version bekommt das heutige Datum.
5. **Committet** alles als `Release X.Y.Z` (Autor *github-actions[bot]*; nur wenn sich etwas geändert hat) und legt den annotierten Tag `X.Y.Z` an.
6. **Pusht in einem Schritt** `main` (nur Fast-Forward), `release/X.Y.Z` und den Tag. Klappt einer davon nicht, wird nichts davon übernommen.

**Build plugin ZIP:** `PayoneCommercePlatform-X.Y.Z.zip` aus dem getaggten Commit mit `src` (inklusive Assets), `composer.json`, `LICENSE`, `INTEGRATION.md`, `CHANGELOG.md` und `CHANGELOG_de-DE.md`.

**Create release:** GitHub-Release `X.Y.Z` mit dem ZIP; die Release Notes sind der Abschnitt der Version aus `CHANGELOG.md`.

Version, Assets und Changelogs gehören in den getaggten Commit, weil Packagist eine Version aus dem Archiv ihres Tags installiert und Tags überspringt, deren Version in der `composer.json` abweicht.

### Schritt 10: Ergebnis prüfen und aufräumen

1. *Code* → rechts **Releases** → `X.Y.Z` öffnen: Unter *Assets* liegt `PayoneCommercePlatform-X.Y.Z.zip`, darüber die Release Notes.
2. *Code* → Branch-Auswahl **main**: Der letzte Commit ist `Release X.Y.Z`.
3. Den Release-Branch löschen: *Code* → Branch-Auswahl → *View all branches* → Papierkorb bei `release/X.Y.Z`.
4. Net Inventors Bescheid geben, dass das Release veröffentlicht ist.

Packagist übernimmt die Version automatisch, sobald das Paket `payone-gmbh/pcp-shopware-6` dort mit dem PAYONE-Repository registriert ist (bisher nicht registriert).

## Net Inventors: Release nach GitLab zurückholen

### Schritt 11: Release-Commit übernehmen

`main` im PAYONE-Repository enthält jetzt zwei Commits, die in GitLab fehlen: den Merge-Commit des Pull Requests und den Commit `Release X.Y.Z`.

```bash
git fetch upstream --tags
git show X.Y.Z:composer.json | grep '"version"'   # zeigt X.Y.Z
git checkout 7.0
git merge --ff-only upstream/main   # oder ein normaler Merge, wenn 7.0 inzwischen weiter ist
git push netinventors-gitlab 7.0    # oder per Merge Request, wenn 7.0 geschützt ist
git push netinventors-github --delete release/X.Y.Z
```

So stehen Version, Assets und Changelogs auch in `7.0`, und der nächste Release-Branch enthält wieder `main`.

## Fehlerbehebung

| Problem                                              | Lösung                                                                                                                                                                                                                 |
| ---------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Nur die Tests laufen, der Rest wird übersprungen     | Der Lauf gehört zum Fork (Schritt 4); Releases entstehen nur im PAYONE-Repository (Schritt 7)                                                                                                                          |
| Nach dem Mergen des Pull Requests passiert nichts    | Der Branch `release/X.Y.Z` fehlt noch im PAYONE-Repository (Schritt 7)                                                                                                                                                 |
| Nach dem Anlegen des Branches startet kein Lauf      | Der Branch heißt nicht `release/X.Y.Z`; löschen und richtig benannt neu anlegen                                                                                                                                        |
| „does not end in a SemVer version“                   | Den Branch `release/X.Y.Z` oder `release/X.Y.Z-<Zusatz>` nennen                                                                                                                                                        |
| „The tag X.Y.Z already exists“                       | Die Version ist schon veröffentlicht; eine neue Version verwenden (z. B. den nächsten RC)                                                                                                                              |
| „main is not contained in release/X.Y.Z“             | Der Branch wurde nicht von `main` angelegt; löschen und von `main` neu anlegen (Schritt 7)                                                                                                                             |
| „No section for X.Y.Z in CHANGELOG…“                 | `changelog/en/X.Y.Z.md` oder `changelog/de/X.Y.Z.md` fehlt oder ist leer; siehe nächste Zeile                                                                                                                          |
| Check oder Test schlägt im PAYONE-Repository fehl    | Net Inventors korrigiert in GitLab und stellt einen neuen Pull Request (Schritte 2 bis 5). PAYONE lehnt einen wartenden Lauf ab (**Reject**), löscht `release/X.Y.Z`, mergt und legt den Branch neu an (Schritte 6, 7) |
| Lauf wartet bei „Commit, tag and push“               | Freigabe steht aus: im Lauf **Review deployments** (Schritt 9)                                                                                                                                                         |
| Neuer Lauf startet nicht, solange ein älterer wartet | Es läuft immer nur ein Release-Lauf; den älteren mit **Reject** ablehnen oder mit **Cancel run** abbrechen                                                                                                             |
| „release/X.Y.Z has moved since this run started“     | Der Branch wurde nach diesem Lauf verändert; den neueren Lauf freigeben                                                                                                                                                |
| Push von `main` oder des Tags abgewiesen             | Schutzregeln blockieren den Workflow; GitHub Actions eine Ausnahme erlauben (Einrichtung B), dann **Re-run jobs** → **Re-run failed jobs**                                                                             |
| ZIP oder Release scheitern nach dem Tag              | Tag und `main` stehen schon; im Lauf **Re-run jobs** → **Re-run failed jobs**, den Branch nicht neu anlegen                                                                                                            |

[Index](index.md) · [English](../en/release.md)
