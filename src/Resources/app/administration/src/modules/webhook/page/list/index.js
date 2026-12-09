import template from './template.html.twig';
import './style.scss';

/**
 * All webhooks: the URL to register at PAYONE and the events received in the last days.
 */
Shopware.Component.register('payone-commerce-platform-webhook-list', {
    template,

    metaInfo() {
        return {
            title: this.$createTitle(),
        };
    },
});
