<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\PaymentMethod;

use Symfony\Component\Filesystem\Path;

final class PcpPaymentMethodRegistryFactory
{
    /**
     * @var array<string, PcpPaymentMethodRegistry>
     */
    private static array $cache = [];

    public static function create(string $directory): PcpPaymentMethodRegistry
    {
        $configurationFile = Path::join($directory, 'Resources/config/payment_methods.php');

        if (isset(self::$cache[$configurationFile])) {
            return self::$cache[$configurationFile];
        }

        /** @var list<class-string<PcpPaymentMethodInterface>> $paymentMethodClasses */
        $paymentMethodClasses = [];

        if (\is_file($configurationFile)) {
            /**
             * @noinspection UsingInclusionOnceReturnValueInspection
             * @var list<class-string<PcpPaymentMethodInterface>> $paymentMethodClasses
             */
            $paymentMethodClasses = (array) require_once $configurationFile;
        }

        return self::$cache[$configurationFile] = new PcpPaymentMethodRegistry($paymentMethodClasses);
    }
}
