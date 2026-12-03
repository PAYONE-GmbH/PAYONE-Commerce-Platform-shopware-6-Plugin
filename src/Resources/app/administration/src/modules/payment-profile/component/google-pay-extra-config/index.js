import template from './template.html.twig';

const { Component } = Shopware;

Component.register('payone-commerce-platform-google-pay-extra-config', {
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

    computed: {
        buttonColorOptions() {
            return [
                { value: 'default', label: this.$t('payone-commerce-platform.google-pay-extra-config.button-color.default') },
                { value: 'white', label: this.$t('payone-commerce-platform.google-pay-extra-config.button-color.white') },
                { value: 'black', label: this.$t('payone-commerce-platform.google-pay-extra-config.button-color.black') },
            ];
        },

        buttonTypeOptions() {
            return [
                { value: 'buy', label: this.$t('payone-commerce-platform.google-pay-extra-config.button-type.buy') },
                { value: 'checkout', label: this.$t('payone-commerce-platform.google-pay-extra-config.button-type.checkout') },
                { value: 'order', label: this.$t('payone-commerce-platform.google-pay-extra-config.button-type.order') },
                { value: 'pay', label: this.$t('payone-commerce-platform.google-pay-extra-config.button-type.pay') },
                { value: 'plain', label: this.$t('payone-commerce-platform.google-pay-extra-config.button-type.plain') },
            ];
        },
    },
});
