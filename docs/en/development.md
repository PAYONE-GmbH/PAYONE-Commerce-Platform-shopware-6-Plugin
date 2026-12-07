# Development

Tooling, tests, QA and CI of the plugin.

## Setup

The plugin is developed inside a Shopware 6.7 installation (Net Inventors development container, plugin under `local-repository/` or `custom/plugins/`). Dev tooling comes from the Composer package `netinventors/shopware6-taskfile`, installed with [bamarni/composer-bin-plugin](https://github.com/bamarni/composer-bin-plugin) into `dev-ops/vendor-bin/taskfile` and used through [Taskfile.yml](../../Taskfile.yml) (`task --list-all`).

- The taskfile needs version **7.1.0-rc9 or newer** (path `dev-ops/vendor-bin`); it is tested with 7.1.0-rc12. The constraint `7.*` without RC stability installs 7.0.x, so install it explicitly: in `dev-ops/vendor-bin/taskfile` run `composer require --dev netinventors/shopware6-taskfile:7.1.0-rc12`.
- `dev-ops/.env` (committed) and `dev-ops/.env.local` (local, not committed) hold the tooling settings, e.g. `PHP_BIN` or image overrides.

## QA tools

ECS, Psalm, Rector, PHPUnuhi and PHPUnit run in the Net Inventors QA images (`netinventors/qa-*` on Docker Hub). Their configuration is part of the image; project-specific adjustments go into `dev-ops/qa/<tool>.php`. This plugin only has [dev-ops/qa/phpunuhi.php](../../dev-ops/qa/phpunuhi.php) (snippet case-style exceptions).

| Task                       | Tool                                                             |
| -------------------------- | ---------------------------------------------------------------- |
| `task ecs:run` / `ecs:fix` | Coding standard                                                  |
| `task psalm:run`           | Static analysis (Shopware 6.7 tool chain)                        |
| `task rector:run`          | Rector dry run (Shopware 6.7 set)                                |
| `task phpunuhi:run`        | Snippet validation (Administration and Storefront)               |
| `task phpunit:run`         | PHPUnit in the Shopware installation (test database `<db>_test`) |
| `task <tool>:config`       | Shows the effective configuration of the image                   |

## Tests

| Suite                                        | Content                                                                                                                     |
| -------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------- |
| [tests/unit](../../tests/unit)               | Unit tests of handlers, mappers, validators, sanitizer, update check, …                                                     |
| [tests/structural](../../tests/structural)   | ACL mapping of admin routes, entity destructors, coverage of the PAYONE API clients and endpoints, SDK isolation            |
| [tests/integration](../../tests/integration) | Payment, webhook, sync, aftersales, pickup and logging flows against a real MySQL/MariaDB database with PAYONE test doubles |
| [tests/storefront](../../tests/storefront)   | DOM tests of the storefront JS with Node's test runner and Happy DOM                                                        |

PHPUnit runs in the image `netinventors/qa-phpunit:php8.x`. The plugin has no own `phpunit.xml`: the image generates configuration and bootstrap at runtime, installs the plugin into the test database and accepts PHPUnit options such as `--testsuite unit` or `--filter`. Without the taskfile:

```bash
docker run --rm --network <database network> \
  -v /path/to/shopware:/path/to/shopware -v "$PWD:$PWD" -w "$PWD" \
  -e SHOPWARE_ROOT=/path/to/shopware -e QA_PROJECT_ROOT="$PWD" -e QA_SHOPWARE_VERSION=6.7 \
  netinventors/qa-phpunit:php8.3
```

The integration tests in `tests/integration` additionally need a disposable database whose name starts with `pcp_test_` and the variables `PCP_TEST_DB_NAME`, `PCP_TEST_DB_HOST`, `PCP_TEST_DB_PORT`, `PCP_TEST_DB_USER`, `PCP_TEST_DB_PASSWORD` (or `PCP_TEST_DB_SOCKET`). Without them these tests are skipped.

Storefront tests:

```bash
npm ci --ignore-scripts --prefix tests/storefront
npm test --prefix tests/storefront
```

## Assets

The Storefront bundle (`src/Resources/app/storefront/dist/`) and the Administration build (`src/Resources/public/administration/`) are **committed**, because Packagist installs a version from the archive of its tag. They are built with `shopware-cli extension build` against the lowest allowed Shopware version (6.7.0.0); the build is reproducible. In the PAYONE repository the *Release* workflow builds and commits them together with the version in `composer.json` (see [release](release.md)). Locally:

```bash
docker run --rm -v "$PWD:/ext" -w /ext ghcr.io/shopware/shopware-cli:0.22.1 extension build /ext
```

Afterwards delete `*.map` files and the by-product `src/Storefront/`, and fix the file owner (the container writes as root). The storefront depends on the npm package `pcp-client-javascript-sdk` ([package.json](../../src/Resources/app/storefront/package.json)); `shopware-cli` installs it during the build.

## CI

| Pipeline                                                  | Trigger                                                      | Jobs                                                                                                                                                                                                                                         |
| --------------------------------------------------------- | ------------------------------------------------------------ | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| GitLab ([.gitlab-ci.yml](../../.gitlab-ci.yml))           | merge requests, tags                                         | Template `shopware6/deployment-base@docker/7.1`: validation, ECS, Psalm (PHP 8.2–8.4), Rector, PHPUnuhi, PHPUnit, installation tests, security advisories; release with internal tooling. Pages, store upload and store update are disabled. |
| GitHub [ci.yml](../../.github/workflows/ci.yml)           | push to `main`, pull requests, manual, called by the release | ECS and Psalm in the QA images; PHPUnit in `qa-phpunit` for PHP 8.2–8.5 with MySQL 8.4 / MariaDB 10.11 / 11.4 inside a Shopware 6.7.16.0 installation                                                                                        |
| GitHub [release.yml](../../.github/workflows/release.yml) | push to `release/X.Y.Z` (in forks only the tests)            | Version, tag and changelog check, CI; after approval (environment `release`): assets and version commit, fast-forward of `main`, tag, ZIP, GitHub release                                                                                    |

The QA image tags are pinned in `ci.yml` and in the GitLab template; update both together. Dependabot ([dependabot.yml](../../.github/dependabot.yml)) updates GitHub Actions and Composer packages weekly (not Shopware itself).

## Changelog

One file per version and language: `changelog/en/<version>.md`, `changelog/de/<version>.md`. [scripts/generate-changelog.sh](../../scripts/generate-changelog.sh) generates the root changelogs `CHANGELOG.md` and `CHANGELOG_de-DE.md` (dates from the git tags). They are committed: the release workflow regenerates them in every release commit, with the release date for the new version, so they are part of the tag, the Packagist archive and the ZIP. Edit only the files in `changelog/`, never the root changelogs, [scripts/changelog-section.sh](../../scripts/changelog-section.sh) prints the section of one version for the release notes.

## Conventions

- Code style: Net Inventors ECS set (from the QA image); `declare(strict_types=1)` and one class per file.
- JSON preferably through the Symfony serializer ([JsonSerializer](../../src/Integration/Serialization/JsonSerializer.php)). Direct `json_encode`/`json_decode` is only used in the SDK middleware, the HTTP exchange recorder, the update check and in tests.
- Logs must not contain secrets, tokens or personal data; everything passes the sanitizer.
- Editor settings: [.editorconfig](../../.editorconfig) (4 spaces, 2 for JSON).
- Merge requests use [.gitlab/merge_request_templates/default.md](../../.gitlab/merge_request_templates/default.md).

[Index](index.md) · [Deutsch](../de/development.md)
