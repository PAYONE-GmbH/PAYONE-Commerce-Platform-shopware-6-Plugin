# Configuration

The plugin is configured in two layers: the **plugin configuration** (Shopware system config, per sales channel) and **payment profiles** (one per payment method, global or per sales channel). A profile inherits every value it does not set from the plugin configuration.

## Plugin configuration

Defined in [config.xml](../../src/Resources/config/config.xml), config domain `PayoneCommercePlatform.config`. Fallback defaults for unset keys are in [PluginConfigDenormalizer.php](../../src/Serializer/Normalizer/PluginConfigDenormalizer.php).

### Configuration

| Key               | Type   | Default     | Effect                                                                                                                |
| ----------------- | ------ | ----------- | --------------------------------------------------------------------------------------------------------------------- |
| `active`          | bool   | `true`      | Plugin active in the sales channel. A payment is refused if this or the profile's `active` is false.                  |
| `minimumLogLevel` | select | `100` Debug | Lowest Monolog level written to the plugin log table.                                                                 |
| `keepLogsDays`    | select | `30`        | `forever`, 30, 60, 90 or 120 days. Older log rows are deleted by the daily task `payone_commerce_platform.clean_log`. |
| `updateCheck`     | bool   | `true`      | Daily check for a newer version (Packagist and GitHub), shown in the Administration. No shop data is sent.            |

### General

| Key                   | Type   | Default            | Effect                                                                                                                               |
| --------------------- | ------ | ------------------ | ------------------------------------------------------------------------------------------------------------------------------------ |
| `environment`         | select | `test`             | `test` or `live`: which credentials are used for new payments and the mode of the storefront SDK. Only set here, never in a profile. |
| `merchantId`          | text   | –                  | PAYONE merchant ID, shared by live and test.                                                                                         |
| `authorizationMethod` | select | `preauthorization` | Default for profiles: pre-authorization or authorization (sale).                                                                     |

### Credentials (live and test)

| Key             | Type     | Effect                                          |
| --------------- | -------- | ----------------------------------------------- |
| `apiKey`        | text     | API key for `environment = live`.               |
| `apiSecret`     | password | API secret for live; also the webhook HMAC key. |
| `testApiKey`    | text     | API key for `environment = test`.               |
| `testApiSecret` | password | API secret for test.                            |

The secrets are stored in plain text in `system_config`. Everyone with the privilege `system_config:read` can read them through the core API; the help text says so. Profile secrets are not affected (see below).

### Status mapping

The fields `status*` choose the action of the Shopware state machine `order_transaction.state` that is run when PAYONE reports a state:

| Field                  | PAYONE state         | Default            |
| ---------------------- | -------------------- | ------------------ |
| `statusPaid`           | `paid`               | `paid`             |
| `statusPartialCapture` | `paid_partially`     | `paid_partially`   |
| `statusRefund`         | `refunded`           | `refund`           |
| `statusPartialRefund`  | `refunded_partially` | `refund_partially` |
| `statusCancelation`    | `cancelled`          | `cancel`           |
| `statusFailed`         | `failed`             | `cancel`           |

`authorized`, `chargeback` and `pending` use fixed actions (`authorize`, `chargeback`, `process`). An empty value, `none` or `do_nothing` skips the transition. The logic is in [TransactionStateSynchronizer.php](../../src/Integration/Payment/TransactionStateSynchronizer.php); see [architecture](architecture.md#status-synchronization).

### Aftersales and Click & Collect

| Key                       | Type                         | Default | Effect                                                                                                                                                                           |
| ------------------------- | ---------------------------- | ------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `automaticAftersales`     | bool                         | `true`  | Order cancelled → cancel, delivery shipped → capture, delivery returned → refund, sent to PAYONE automatically. Users with only `order_delivery:update` can move money this way. |
| `pickupShippingMethodIds` | shipping method multi-select | –       | Click & Collect shipping methods: their delivery states are taken from the PAYONE item statuses.                                                                                 |

## Payment profiles

Entity `payone_commerce_platform_payment_profile` ([PaymentProfileDefinition.php](../../src/Core/Content/PaymentProfile/PaymentProfileDefinition.php)), managed in the Administration under *Settings > Plugins > PAYONE Commerce*.

- **Scope:** `salesChannelId = NULL` is a global profile, otherwise the profile applies to one sales channel. A unique key allows one global profile and one profile per sales channel for each payment method.
- **Resolution** ([PaymentProfileResolver.php](../../src/Service/PaymentProfileResolver.php)): the profile of the sales channel wins over the global profile. Without any profile the payment method cannot be used; the checkout shows the snippet `paymentConfigurationUnavailable`. **The installer creates no profiles**, they have to be created after installation.
- **Inheritance:** the value `inherit` (default of most fields) is replaced by the plugin configuration of the same sales channel. `active`, `provideNarrativeText` and `extraConfig` are never inherited.
- **Fields:** `active`, `authorizationMethod`, `provideNarrativeText`, `merchantId`, `apiKey`, `apiSecret`, `testApiKey`, `testApiSecret`, the 15 status fields and `extraConfig` (JSON, per provider).
- **Secrets:** `apiSecret` and `testApiSecret` have the `ApiAware` flag removed: the Admin API can write but never read them. The JSON serialization strips them, and search criteria that score by a secret are rejected ([PaymentProfileSecretCriteriaSubscriber.php](../../src/Core/Content/PaymentProfile/PaymentProfileSecretCriteriaSubscriber.php)). The values themselves are stored in plain text in the table.

### Provider settings (`extraConfig`)

| Payment method (technical name)                                                    | Settings                                                                                                                                                                       |
| ---------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Credit card (`pcp_card`)                                                           | `allowedCardSchemes` (default: visa, amex, mastercard, maestro, jcb, diners), `showCardholderName`, about 50 styling fields of the hosted card form, icons, `customTextConfig` |
| Apple Pay (`pcp_apple_pay`)                                                        | `merchantIdentifier` (required), `displayName`, `domainName` (without protocol), `supportedNetworks`, `domainAssociation`; certificate and private key are uploaded separately |
| Google Pay (`pcp_google_pay`)                                                      | `merchantId` (Google), `merchantName`, `buttonColor`, `buttonType`                                                                                                             |
| PayPal (`pcp_paypal_v2`)                                                           | `addressSelectionAtPayPal`, `javaScriptSdkFlow`, `payPalMerchantId` (live), `payLaterEnabled` |
| SEPA direct debit (`pcp_debit`)                                                    | `creditorId` (required)                                                                                                                                                        |
| Secured invoice / direct debit (`pcp_secured_invoice`, `pcp_secured_direct_debit`) | `paylaPartnerId`, `paylaMerchantId`, `bnplTermsUrl`, `bnplPrivacyUrl` (HTTPS required)                                                                                         |
| Wero (`pcp_wero`)                                                                  | `captureTrigger` (PAYONE does not support pre-authorization for Wero yet), `allowedCountries` (default DE, BE)                                                                 |

### PayPal JavaScript SDK flow

With `javaScriptSdkFlow`, the PayPal button (PayPal JavaScript SDK) replaces the order button on the confirm page. On click the order is placed, PAYONE creates the PayPal order (`javaScriptSdkFlow: true`) and the customer approves it in the PayPal window. The shop then confirms the approval at PAYONE (`complete-order` with `CONFIRM_ORDER_STATUS`) and continues to the finish page. If the customer closes the PayPal window, they can pay again on a page of its own (`/pcp/paypal/{token}`).

- The button is always rendered with PAYONE's PayPal client ID (fixed for test and live).
- `payPalMerchantId`: your PayPal merchant ID for live (13 characters). In test mode the fixed test merchant ID `3QK84QGGJE5HW` is used. If it is missing or invalid in live mode, the redirect is used automatically.
- `payLaterEnabled`: also shows PayPal's "Pay Later" button (otherwise it is hidden with `disable-funding=paylater`).
- The SDK is loaded from `https://www.paypal.com/sdk/js`. If you set a Content Security Policy, allow `*.paypal.com` (and `*.paypalobjects.com`) for `script-src`, `frame-src`, `img-src` and `connect-src`.

Setup notes per payment method (Apple Pay certificate, domain verification, Google Pay merchant, BNPL URLs) are in [INTEGRATION.md](../../INTEGRATION.md) (German).

### Apple Pay certificate and key

Uploaded per profile in the Administration (routes under `/api/_action/payone-commerce-platform/apple-pay-certificate/{profileId}`). Stored in Shopware's private filesystem under `payone-commerce-platform/apple-pay/<profileId>/`:

- `merchant_id.pem`: the merchant identity certificate (PEM, plain text). Expired certificates are refused.
- `merchant_id.key`: the private key, encrypted with XChaCha20-Poly1305; the key is derived from `APP_SECRET` with HKDF and bound to the profile ID. A passphrase is only used during upload and not stored.

**After a change of `APP_SECRET` the private key can no longer be decrypted and must be uploaded again.** See [ApplePayCertificateStore.php](../../src/Provider/ApplePay/ApplePayCertificateStore.php).

## Permissions

The plugin adds two roles to the Administration ([acl/index.js](../../src/Resources/app/administration/src/acl/index.js)):

| Role                  | Levels                           | Grants                                                                                      |
| --------------------- | -------------------------------- | ------------------------------------------------------------------------------------------- |
| `pcp_payment_profile` | viewer, editor, creator, deleter | Payment profiles; editor also covers connection tests and the Apple Pay certificate upload. |
| `pcp_log`             | viewer                           | Plugin log (includes order and customer viewer).                                            |

Order actions in the PAYONE tab need `order:update`; capture, refund, cancel and pause additionally need `order_transaction:update`, which no standard role contains. The update notice needs `system.plugin_maintain`. All Admin API routes are listed in [architecture](architecture.md#routes).

[Index](index.md) · [Deutsch](../de/configuration.md)
