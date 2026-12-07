import template from './template.html.twig';

const { Component } = Shopware;

Component.register('payone-commerce-platform-paypal-v2-extra-config', {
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
});
