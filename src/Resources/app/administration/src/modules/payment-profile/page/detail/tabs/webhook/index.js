import template from './template.html.twig';

/**
 * The webhook URL and the webhooks PAYONE sent for the merchant of this profile.
 */
Shopware.Component.register('payone-payment-profile-detail-webhook', {
    template,

    inheritAttrs: false,

    props: {
        profile: {
            type: Object,
            required: true,
        },
    },
});
