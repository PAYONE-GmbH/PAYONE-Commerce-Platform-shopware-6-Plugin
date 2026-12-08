# PAYONE Commerce Platform for Shopware 6

Shopware 6.7 plugin for the PAYONE Commerce Platform: checkout with credit card, Apple Pay, Google Pay, PayPal, Wero, SEPA direct debit and PAYONE Secured Invoice and Direct Debit, payment status from PAYONE, webhooks, and aftersales (capture, cancel, refund) from the Administration or automatically from order and delivery states.

## Quick facts

|             |                                                                                                                  |
| ----------- | ---------------------------------------------------------------------------------------------------------------- |
| Package     | `payone-gmbh/pcp-shopware-6`, plugin `PayoneCommercePlatform`, version 7.0.0                                     |
| Requires    | PHP ≥ 8.3, Shopware 6.7, `payone-gmbh/pcp-serversdk-php` ^1.14, `netinventors/shopware6-plugin-installer` ^7.1.1 |
| Browser SDK | `pcp-client-javascript-sdk` 1.4.0 (bundled in the committed storefront build)                                    |
| Runs        | inside a Shopware shop; needs the scheduled task runner and message queue workers                                |
| License     | [MIT](LICENSE)                                                                                                   |

## Quick start

In the Shopware project (the package is not on Packagist yet; until then use the ZIP of a GitHub release, see [operations](docs/en/operations.md#install)):

```bash
composer require payone-gmbh/pcp-shopware-6
bin/console plugin:refresh
bin/console plugin:install --activate PayoneCommercePlatform
bin/console scheduled-task:register
```

Then create a payment profile for each payment method in *Settings > Plugins > PAYONE Commerce*, enter merchant ID and credentials, and register the webhook `https://<shop-domain>/api/_action/payone-commerce-platform/webhook` in the PAYONE portal. Details: [operations](docs/en/operations.md) and [INTEGRATION.md](INTEGRATION.md) (German setup guide for merchants).

## Project structure

| Path                         | Content                                                                                                                          |
| ---------------------------- | -------------------------------------------------------------------------------------------------------------------------------- |
| `src/`                       | Plugin code: PAYONE SDK wrapper, payment flow, providers, webhooks, aftersales, Administration and Storefront sources and builds |
| `tests/`                     | Unit, structural and integration tests (PHPUnit), storefront DOM tests (Node)                                                    |
| `changelog/`                 | Changelog per version and language                                                                                               |
| `docs/`                      | Detailed documentation in English and German                                                                                     |
| `dev-ops/`                   | Dev tooling (taskfile package, QA adjustments)                                                                                   |
| `scripts/`                   | Changelog generation for releases                                                                                                |
| `.github/`, `.gitlab-ci.yml` | CI and release pipelines                                                                                                         |

## Documentation

| Topic          | English                                     | Deutsch                                     |
| -------------- | ------------------------------------------- | ------------------------------------------- |
| Index          | [index](docs/en/index.md)                   | [Index](docs/de/index.md)                   |
| Overview       | [overview](docs/en/overview.md)             | [Überblick](docs/de/overview.md)            |
| Architecture   | [architecture](docs/en/architecture.md)     | [Architektur](docs/de/architecture.md)      |
| Configuration  | [configuration](docs/en/configuration.md)   | [Konfiguration](docs/de/configuration.md)   |
| Administration | [administration](docs/en/administration.md) | [Administration](docs/de/administration.md) |
| Data           | [data](docs/en/data.md)                     | [Daten](docs/de/data.md)                    |
| Operations     | [operations](docs/en/operations.md)         | [Betrieb](docs/de/operations.md)            |
| Development    | [development](docs/en/development.md)       | [Entwicklung](docs/de/development.md)       |
| Release        | [release](docs/en/release.md)               | [Release](docs/de/release.md)               |

## Important notes

- The installation creates **no payment profiles**; a payment method only works once a profile exists.
- The global API secrets in the plugin configuration are readable for everyone with `system_config:read`; grant it only to users who may access the PAYONE account.
- After a change of `APP_SECRET` the Apple Pay private key has to be uploaded again.
