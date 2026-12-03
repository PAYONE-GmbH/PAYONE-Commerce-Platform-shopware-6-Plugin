<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Enum;

enum PaymentType: string
{
    case Sale               = 'SALE';
    case Reservation        = 'RESERVATION';
    case Capture            = 'CAPTURE';
    case Refund             = 'REFUND';
    case Reversal           = 'REVERSAL';
    case Chargeback         = 'CHARGEBACK';
    case ChargebackReversal = 'CHARGEBACK_REVERSAL';
    case CreditNote         = 'CREDIT_NOTE';
    case DebitNote          = 'DEBIT_NOTE';
}
