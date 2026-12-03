import template from './template.html.twig';

const { Component }     = Shopware;
const { ShopwareError } = Shopware.Classes;

// Mirrors WeroExtraConfig::DEFAULT_ALLOWED_COUNTRIES, the countries PAYONE accepts Wero for.
const DEFAULT_ALLOWED_COUNTRIES = ['DE', 'BE'];
// Countries Wero is rolling out to; offered so merchants can enable them once PAYONE supports them.
const WERO_COUNTRIES = ['DE', 'BE', 'FR', 'LU', 'NL'];

Component.register('payone-commerce-platform-wero-extra-config', {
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

    validateExtraConfig(extraConfig) {
        if ((extraConfig.allowedCountries || []).length > 0) {
            return {};
        }

        return {
            allowedCountries: new ShopwareError({
                code: Shopware.Service('entityValidationService').constructor.ERROR_CODE_REQUIRED,
            }),
        };
    },

    computed: {
        captureTriggerOptions() {
            return [
                { value: 'shipping', label: this.$t('payone-commerce-platform.wero-extra-config.capture-trigger.shipping') },
                { value: 'delivery', label: this.$t('payone-commerce-platform.wero-extra-config.capture-trigger.delivery') },
                { value: 'availability', label: this.$t('payone-commerce-platform.wero-extra-config.capture-trigger.availability') },
                { value: 'serviceFulfillment', label: this.$t('payone-commerce-platform.wero-extra-config.capture-trigger.serviceFulfillment') },
                { value: 'other', label: this.$t('payone-commerce-platform.wero-extra-config.capture-trigger.other') },
            ];
        },

        allowedCountryOptions() {
            return WERO_COUNTRIES.map((iso) => ({
                value: iso,
                label: this.$t('payone-commerce-platform.wero-extra-config.country.' + iso.toLowerCase()),
            }));
        },
    },

    created() {
        // Profiles saved before this setting existed only hold the capture trigger.
        if (!Array.isArray(this.extraConfig.allowedCountries)) {
            this.extraConfig.allowedCountries = [...DEFAULT_ALLOWED_COUNTRIES];
        }
    },
});
