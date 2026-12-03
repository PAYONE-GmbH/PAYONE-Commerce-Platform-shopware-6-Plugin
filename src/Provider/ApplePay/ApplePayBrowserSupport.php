<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Provider\ApplePay;

/**
 * Safari offers Apple Pay natively; Chrome and Firefox get it through Apple's JS SDK (payment on the iPhone via
 * QR code). Same browsers as the PayonePayment plugin, which asks ua-parser for the families Safari, Mobile
 * Safari, Chrome, Chrome Mobile, Firefox and Firefox Mobile.
 */
final readonly class ApplePayBrowserSupport
{
    /**
     * Browsers and web views that also send a Chrome, Safari or Firefox token but belong to another family. That
     * includes Chrome and Firefox on iOS, which ua-parser reports as "Chrome Mobile iOS" and "Firefox iOS".
     */
    private const OTHER_FAMILIES = '~\b(?:Edg|EdgA|EdgiOS|Edge|OPR|OPT|OPiOS|Opera|SamsungBrowser|YaBrowser|UCBrowser|'
        . 'Vivaldi|Silk|HeadlessChrome|Electron|CriOS|FxiOS|Chromium|PaleMoon|SeaMonkey|FBAN|FBAV|Instagram|'
        . 'MiuiBrowser|HuaweiBrowser|DuckDuckGo|GSA|Snapchat|Line|Whale|Puffin|\w*[Bb]ot)/|; wv\)~';

    public function supports(string|null $userAgent): bool
    {
        if (null === $userAgent || '' === $userAgent || preg_match(self::OTHER_FAMILIES, $userAgent)) {
            return false;
        }

        return (bool) preg_match('~\bChrome/\d|\bFirefox/\d|\bVersion/\d[^ ]*(?: Mobile/\w+)? Safari/~', $userAgent);
    }
}
