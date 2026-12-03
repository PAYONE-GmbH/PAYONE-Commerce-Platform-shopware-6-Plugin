<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Provider\Card\Struct;

use PayoneCommercePlatform\Shopware6\Struct\PcpExtraConfigInterface;

final readonly class CardExtraConfig implements PcpExtraConfigInterface
{
    /**
     * @param list<string> $allowedCardSchemes
     */
    public function __construct(
        public array $allowedCardSchemes,
        public bool $showCardholderName,
        public string $formBgColor,
        public string $formMarginLeft,
        public string $formMarginRight,
        public string $fieldBgColor,
        public string $fieldBorder,
        public string $fieldOutline,
        public string $fieldLabelColor,
        public string $fieldPlaceholderColor,
        public string $fieldTextColor,
        public string $fieldErrorCodeColor,
        public string $fontFamily,
        public string $fontUrl,
        public string $btnBgColor,
        public string $btnTextColor,
        public string $btnBorderColor,
        public string $separatorColor,
        public string $separatorTextColor,
        public string $inputBorderRadius,
        public string $inputBorderColorDefault,
        public string $inputBorderColorSuccess,
        public string $inputBorderColorError,
        public string $inputFocusOutline,
        public string $inputPadding,
        public string $iconWidth,
        public string $iconPaddingRight,
        public string $fieldSpacingVertical,
        public string $labelMarginBottom,
        public string $inputMarginBottom,
        public string $errorMarginBottom,
        public string $buttonMarginBottom,
        public string $labelStyleFontSize,
        public string $labelStyleFontWeight,
        public string $labelStyleFontSizeMobile,
        public string $inputStyleFontSize,
        public string $inputStyleFontWeight,
        public string $inputStyleFontSizeMobile,
        public string $errorValidationStyleFontSize,
        public string $errorValidationStyleFontWeight,
        public string $errorValidationStyleFontSizeMobile,
        public string $manualEntryFormLabelStyleFontSize,
        public string $manualEntryFormLabelStyleFontWeight,
        public string $manualEntryFormLabelStyleFontSizeMobile,
        public string $checkboxLabelStyleFontSize,
        public string $checkboxLabelStyleFontWeight,
        public string $checkboxLabelStyleFontSizeMobile,
        public string $termsTextStyleFontSize,
        public string $termsTextStyleFontWeight,
        public string $termsTextStyleFontSizeMobile,
        public bool $useCustomValidationIcons,
        public bool $showCardBrandIcons,
        public string $successIcon,
        public string $errorIcon,
        public string $customTextConfig,
    ) {
    }
}
