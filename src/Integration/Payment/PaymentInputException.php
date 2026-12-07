<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Integration\Payment;

/**
 * Invalid or incomplete payment data entered by the customer (e.g. a mistyped IBAN or a missing mandate consent).
 * Unlike configuration problems, which remain plain \InvalidArgumentException, this is expected customer behaviour.
 */
final class PaymentInputException extends \InvalidArgumentException
{
}
