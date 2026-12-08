<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Provider\PayPal;

use PayoneCommercePlatform\Shopware6\Core\Payone\Enum\AuthorizationMode;
use PayoneCommercePlatform\Shopware6\Core\Payone\Enum\Environment;
use PayoneCommercePlatform\Shopware6\Provider\PayPal\Struct\PayPalV2ExtraConfig;

/**
 * Settings of the PayPal JavaScript SDK for PAYONE. The button is always rendered with PAYONE's PayPal client ID;
 * the merchant is identified by its PayPal merchant ID. In test mode PAYONE's fixed sandbox merchant is used.
 */
final class PayPalSdkSettings
{
    public const LIVE_CLIENT_ID = 'AVNBj3ypjSFZ8jE7shhaY2mVydsWsSrjmHk0qJxmgJoWgHESqyoG35jLOhH3GzgEPHmw7dMFnspH6vim';

    public const TEST_CLIENT_ID = 'AUn5n-4qxBUkdzQBv6f8yd8F4AWdEvV6nLzbAifDILhKGCjOS62qQLiKbUbpIKH_O2Z3OL8CvX7ucZfh';

    public const TEST_MERCHANT_ID = '3QK84QGGJE5HW';

    public const SDK_URL = 'https://www.paypal.com/sdk/js';

    public static function clientId(Environment $environment): string
    {
        return Environment::Test === $environment ? self::TEST_CLIENT_ID : self::LIVE_CLIENT_ID;
    }

    /**
     * The PayPal merchant ID for the SDK, or null when none (or an invalid one) is configured for live.
     */
    public static function merchantId(PayPalV2ExtraConfig $config, Environment $environment): string|null
    {
        if (Environment::Test === $environment) {
            return self::TEST_MERCHANT_ID;
        }

        return self::isValidMerchantId($config->payPalMerchantId) ? $config->payPalMerchantId : null;
    }

    /**
     * The JavaScript SDK flow needs a merchant ID. Without one in live, PayPal falls back to the redirect flow,
     * so a missing setting never blocks the checkout.
     */
    public static function usesSdkFlow(PayPalV2ExtraConfig $config, Environment $environment): bool
    {
        return $config->javaScriptSdkFlow && null !== self::merchantId($config, $environment);
    }

    /**
     * URL of the PayPal JavaScript SDK. The intent must match the PayPal order PAYONE created: a pre-authorization
     * is an "authorize" order, a sale a "capture" order.
     */
    public static function sdkUrl(
        PayPalV2ExtraConfig $config,
        Environment $environment,
        string $currency,
        AuthorizationMode $mode,
    ): string|null {
        $merchantId = self::merchantId($config, $environment);

        if (null === $merchantId || 1 !== preg_match('/^[A-Z]{3}$/', $currency)) {
            return null;
        }
        $query = [
            'client-id'   => self::clientId($environment),
            'merchant-id' => $merchantId,
            'currency'    => $currency,
            'intent'      => AuthorizationMode::PreAuthorization === $mode ? 'authorize' : 'capture',
            'commit'      => 'true',
            'components'  => 'buttons',
        ];
        $query[$config->payLaterEnabled ? 'enable-funding' : 'disable-funding'] = 'paylater';

        return self::SDK_URL . '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }

    /** PayPal merchant IDs (payer IDs) are 13 upper case letters and digits. */
    public static function isValidMerchantId(string $merchantId): bool
    {
        return 1 === preg_match('/^[A-Z0-9]{13}$/', $merchantId);
    }
}
