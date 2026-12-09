import './page/list';

Shopware.Module.register('payone-commerce_platform_webhook', {
    type: 'plugin',
    name: 'PayoneCommercePlatformWebhook',
    title: 'payone-commerce-platform.webhook.list.title',
    description: 'payone-commerce-platform.webhook.list.description',
    icon: 'regular-share',
    color: '#00457C',

    routes: {
        list: {
            component: 'payone-commerce-platform-webhook-list',
            path: 'list',
            meta: {
                privilege: 'pcp_log.viewer',
            },
        },
    },
});
