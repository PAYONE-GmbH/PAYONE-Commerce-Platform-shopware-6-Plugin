<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Provider\Card\Serializer;

use PayoneCommercePlatform\Shopware6\Provider\Card\PaymentHandler\CardPaymentHandler;
use PayoneCommercePlatform\Shopware6\Provider\Card\Struct\CardExtraConfig;
use PayoneCommercePlatform\Shopware6\Struct\PcpExtraConfigDenormalizerInterface;
use Symfony\Component\Serializer\Exception\NotNormalizableValueException;

final class CardExtraConfigDenormalizer implements PcpExtraConfigDenormalizerInterface
{
    #[\Override]
    public function denormalize(
        $data,
        string $type,
        string|null $format = null,
        array $context = [],
    ): CardExtraConfig {
        if (!\is_array($data)) {
            throw new NotNormalizableValueException(\sprintf(
                'Expected an array to denormalize "%s", got "%s".',
                CardExtraConfig::class,
                \get_debug_type($data),
            ));
        }

        /** @var list<string> $allowedCardSchemes */
        $allowedCardSchemes = \is_array($data['allowedCardSchemes'] ?? null)
            ? $data['allowedCardSchemes']
            : array_keys(CardPaymentHandler::PRODUCTS);

        return new CardExtraConfig(
            allowedCardSchemes: $allowedCardSchemes,
            showCardholderName: (bool) ($data['showCardholderName'] ?? true),
            formBgColor: (string) ($data['formBgColor'] ?? ''),
            formMarginLeft: (string) ($data['formMarginLeft'] ?? ''),
            formMarginRight: (string) ($data['formMarginRight'] ?? ''),
            fieldBgColor: (string) ($data['fieldBgColor'] ?? ''),
            fieldBorder: (string) ($data['fieldBorder'] ?? ''),
            fieldOutline: (string) ($data['fieldOutline'] ?? ''),
            fieldLabelColor: (string) ($data['fieldLabelColor'] ?? ''),
            fieldPlaceholderColor: (string) ($data['fieldPlaceholderColor'] ?? ''),
            fieldTextColor: (string) ($data['fieldTextColor'] ?? ''),
            fieldErrorCodeColor: (string) ($data['fieldErrorCodeColor'] ?? ''),
            fontFamily: (string) ($data['fontFamily'] ?? ''),
            fontUrl: (string) ($data['fontUrl'] ?? ''),
            btnBgColor: (string) ($data['btnBgColor'] ?? ''),
            btnTextColor: (string) ($data['btnTextColor'] ?? ''),
            btnBorderColor: (string) ($data['btnBorderColor'] ?? ''),
            separatorColor: (string) ($data['separatorColor'] ?? ''),
            separatorTextColor: (string) ($data['separatorTextColor'] ?? ''),
            inputBorderRadius: (string) ($data['inputBorderRadius'] ?? ''),
            inputBorderColorDefault: (string) ($data['inputBorderColorDefault'] ?? ''),
            inputBorderColorSuccess: (string) ($data['inputBorderColorSuccess'] ?? ''),
            inputBorderColorError: (string) ($data['inputBorderColorError'] ?? ''),
            inputFocusOutline: (string) ($data['inputFocusOutline'] ?? ''),
            inputPadding: (string) ($data['inputPadding'] ?? ''),
            iconWidth: (string) ($data['iconWidth'] ?? ''),
            iconPaddingRight: (string) ($data['iconPaddingRight'] ?? ''),
            fieldSpacingVertical: (string) ($data['fieldSpacingVertical'] ?? ''),
            labelMarginBottom: (string) ($data['labelMarginBottom'] ?? ''),
            inputMarginBottom: (string) ($data['inputMarginBottom'] ?? ''),
            errorMarginBottom: (string) ($data['errorMarginBottom'] ?? ''),
            buttonMarginBottom: (string) ($data['buttonMarginBottom'] ?? ''),
            labelStyleFontSize: (string) ($data['labelStyleFontSize'] ?? ''),
            labelStyleFontWeight: (string) ($data['labelStyleFontWeight'] ?? ''),
            labelStyleFontSizeMobile: (string) ($data['labelStyleFontSizeMobile'] ?? ''),
            inputStyleFontSize: (string) ($data['inputStyleFontSize'] ?? ''),
            inputStyleFontWeight: (string) ($data['inputStyleFontWeight'] ?? ''),
            inputStyleFontSizeMobile: (string) ($data['inputStyleFontSizeMobile'] ?? ''),
            errorValidationStyleFontSize: (string) ($data['errorValidationStyleFontSize'] ?? ''),
            errorValidationStyleFontWeight: (string) ($data['errorValidationStyleFontWeight'] ?? ''),
            errorValidationStyleFontSizeMobile: (string) ($data['errorValidationStyleFontSizeMobile'] ?? ''),
            manualEntryFormLabelStyleFontSize: (string) ($data['manualEntryFormLabelStyleFontSize'] ?? ''),
            manualEntryFormLabelStyleFontWeight: (string) ($data['manualEntryFormLabelStyleFontWeight'] ?? ''),
            manualEntryFormLabelStyleFontSizeMobile: (string) ($data['manualEntryFormLabelStyleFontSizeMobile'] ?? ''),
            checkboxLabelStyleFontSize: (string) ($data['checkboxLabelStyleFontSize'] ?? ''),
            checkboxLabelStyleFontWeight: (string) ($data['checkboxLabelStyleFontWeight'] ?? ''),
            checkboxLabelStyleFontSizeMobile: (string) ($data['checkboxLabelStyleFontSizeMobile'] ?? ''),
            termsTextStyleFontSize: (string) ($data['termsTextStyleFontSize'] ?? ''),
            termsTextStyleFontWeight: (string) ($data['termsTextStyleFontWeight'] ?? ''),
            termsTextStyleFontSizeMobile: (string) ($data['termsTextStyleFontSizeMobile'] ?? ''),
            useCustomValidationIcons: (bool) ($data['useCustomValidationIcons'] ?? false),
            showCardBrandIcons: (bool) ($data['showCardBrandIcons'] ?? false),
            successIcon: (string) ($data['successIcon'] ?? ''),
            errorIcon: (string) ($data['errorIcon'] ?? ''),
            customTextConfig: (string) ($data['customTextConfig'] ?? ''),
        );
    }

    #[\Override]
    public function supportsDenormalization($data, string $type, string|null $format = null, array $context = []): bool
    {
        return CardExtraConfig::class === $type;
    }

    #[\Override]
    public function getSupportedTypes(string|null $format): array
    {
        return [ CardExtraConfig::class => false ];
    }
}
