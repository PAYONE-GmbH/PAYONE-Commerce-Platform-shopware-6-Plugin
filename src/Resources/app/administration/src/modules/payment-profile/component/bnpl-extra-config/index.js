import template from './template.html.twig';

const constraintError = () => new Shopware.Classes.ShopwareError({
    code: 'FRAMEWORK__WRITE_CONSTRAINT_VIOLATION',
});

const config = {
    template,

    props: {
        extraConfig: {
            type: Object,
            required: true,
        },
        extraConfigErrors: {
            type: Object,
            default: () => ({}),
        },
    },

    validateExtraConfig(extra) {
        const errors = {};

        ['paylaPartnerId', 'paylaMerchantId'].forEach((key) => {
            if (!/^[a-zA-Z0-9_-]{1,100}$/.test(extra[key] || '')) {
                errors[key] = constraintError();
            }
        });

        ['bnplTermsUrl', 'bnplPrivacyUrl'].forEach((key) => {
            if (!/^https:\/\/[^\s/]+\//.test(extra[key] || '')) {
                errors[key] = constraintError();
            }
        });

        return errors;
    },
};

Shopware.Component.register(
    'payone-commerce-platform-secured-invoice-extra-config',
    config,
);
Shopware.Component.register(
    'payone-commerce-platform-secured-direct-debit-extra-config',
    { ...config },
);
