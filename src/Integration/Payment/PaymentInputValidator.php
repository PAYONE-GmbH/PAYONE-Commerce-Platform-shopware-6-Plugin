<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Integration\Payment;

use Symfony\Component\Validator\Constraints\Iban;
use Symfony\Component\Validator\Validator\ValidatorInterface;

final readonly class PaymentInputValidator
{
    private const SEPA_IBAN_COUNTRIES = [
        'AD', 'AL', 'AT', 'BE', 'BG', 'CH', 'CY', 'CZ', 'DE', 'DK', 'EE', 'ES', 'FI', 'FR', 'GB', 'GI', 'GR',
        'HR', 'HU', 'IE', 'IS', 'IT', 'LI', 'LT', 'LU', 'LV', 'MC', 'MD', 'ME', 'MK', 'MT', 'NL', 'NO', 'PL',
        'PT', 'RO', 'RS', 'SE', 'SI', 'SK', 'SM', 'VA',
    ];

    public function __construct(
        private ValidatorInterface $validator,
    ) {
    }

    /** @param array<string, mixed> $input */
    public function required(array $input, string $key, int $maxLength): string
    {
        $value = $input[$key] ?? null;

        if (!is_string($value) || '' === trim($value) || strlen($value) > $maxLength) {
            throw new PaymentInputException('Invalid payment input: ' . $key);
        }

        return $value;
    }

    public function validIban(string $iban): bool
    {
        $iban = $this->normalizeIban($iban);

        if (strlen($iban) > 34 || !in_array(substr($iban, 0, 2), self::SEPA_IBAN_COUNTRIES, true)) {
            return false;
        }

        return 0 === count($this->validator->validate($iban, new Iban()));
    }

    public function normalizeIban(string $iban): string
    {
        return strtoupper(preg_replace('/\s/', '', $iban) ?? '');
    }
}
