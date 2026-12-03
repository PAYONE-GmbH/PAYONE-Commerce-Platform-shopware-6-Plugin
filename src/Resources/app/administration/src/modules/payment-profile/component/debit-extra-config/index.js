import template from './template.html.twig';

const { Component }     = Shopware;
const { ShopwareError } = Shopware.Classes;

Component.register('payone-commerce-platform-debit-extra-config', {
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
        if (Shopware.Service('validationService').required(extraConfig.creditorId)) {
            return {};
        }

        return {
            creditorId: new ShopwareError({
                code: Shopware.Service('entityValidationService').constructor.ERROR_CODE_REQUIRED,
            }),
        };
    },
});
