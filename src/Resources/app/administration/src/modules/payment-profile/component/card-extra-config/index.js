import template from './template.html.twig';

const { Component } = Shopware;

// Every field here defaults to '' in PaymentMethod\Card\CardPaymentMethod::getDefaultExtraConfig() —
// used only to decide whether the styling cards should start expanded, never sent anywhere.
const STYLING_STRING_FIELDS = [
    'formBgColor', 'formMarginLeft', 'formMarginRight', 'fieldBgColor', 'fieldBorder', 'fieldOutline',
    'fieldLabelColor', 'fieldPlaceholderColor', 'fieldTextColor', 'fieldErrorCodeColor', 'fontFamily',
    'fontUrl', 'btnBgColor', 'btnTextColor', 'btnBorderColor', 'separatorColor', 'separatorTextColor',
    'inputBorderRadius', 'inputBorderColorDefault', 'inputBorderColorSuccess', 'inputBorderColorError',
    'inputFocusOutline', 'inputPadding', 'iconWidth', 'iconPaddingRight', 'fieldSpacingVertical',
    'labelMarginBottom', 'inputMarginBottom', 'errorMarginBottom', 'buttonMarginBottom',
    'labelStyleFontSize', 'labelStyleFontWeight', 'labelStyleFontSizeMobile',
    'inputStyleFontSize', 'inputStyleFontWeight', 'inputStyleFontSizeMobile',
    'errorValidationStyleFontSize', 'errorValidationStyleFontWeight', 'errorValidationStyleFontSizeMobile',
    'manualEntryFormLabelStyleFontSize', 'manualEntryFormLabelStyleFontWeight', 'manualEntryFormLabelStyleFontSizeMobile',
    'checkboxLabelStyleFontSize', 'checkboxLabelStyleFontWeight', 'checkboxLabelStyleFontSizeMobile',
    'termsTextStyleFontSize', 'termsTextStyleFontWeight', 'termsTextStyleFontSizeMobile',
    'successIcon', 'errorIcon', 'customTextConfig',
];

Component.register('payone-commerce-platform-card-extra-config', {
    template,

    props: {
        extraConfig: {
            type: Object,
            required: true,
        },
        extraConfigErrors: {
            type: Object,
            required: false,
            default: () => ({}),
        },
    },

    data() {
        return {
            // Purely a local display toggle — which styling values are actually set lives in
            // extraConfig alone, this never gets saved. Starts expanded when the profile already
            // has custom styling (editing an existing profile), collapsed otherwise (new profile).
            showCustomStyling: this.hasCustomStyling(),
        };
    },

    computed: {
        allowedCardSchemeOptions() {
            const schemes = ['visa', 'mastercard', 'amex', 'diners', 'discover', 'jcb', 'maestro', 'unionpay'];

            return schemes.map((scheme) => ({
                value: scheme,
                label: this.$t('payone-commerce-platform.card-extra-config.card-scheme.' + scheme),
            }));
        },
    },

    methods: {
        hasCustomStyling() {
            const hasStringValue = STYLING_STRING_FIELDS.some((field) => '' !== (this.extraConfig[field] || ''));

            return hasStringValue
                || true === this.extraConfig.useCustomValidationIcons
                || true === this.extraConfig.showCardBrandIcons;
        },
    },
});
