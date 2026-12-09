import template from './template.html.twig';
import './style.scss';

export const WEBHOOK_PATH = '_action/payone-commerce-platform/webhook';

/**
 * The URL PAYONE must send webhooks to. Built from the Admin API URL the administration itself uses, so it is
 * the shop's public address. Also placed in the plugin configuration (config.xml), which binds a value to it
 * that it ignores.
 */
export function webhookUrl() {
    const apiPath = Shopware.Context.api.apiResourcePath ?? '/api';

    return new URL(`${apiPath.replace(/\/+$/, '')}/${WEBHOOK_PATH}`, window.location.origin).href;
}

Shopware.Component.register('payone-commerce-platform-webhook-url', {
    template,

    inject: ['acl'],

    props: {
        // Bound by the plugin configuration; not used.
        value: {
            required: false,
            default: null,
        },
        showOverviewLink: {
            type: Boolean,
            required: false,
            default: true,
        },
    },

    computed: {
        url() {
            return webhookUrl();
        },

        canViewOverview() {
            return this.showOverviewLink && this.acl.can('pcp_log.viewer');
        },
    },
});
