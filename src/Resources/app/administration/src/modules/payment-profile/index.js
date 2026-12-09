import './page/list';
import './page/detail';
import './component/sidebar-filter';
import './component/test-connection-button';
import './component/apple-pay-extra-config';
import './component/card-extra-config';
import './component/debit-extra-config';
import './component/bnpl-extra-config';
import './component/google-pay-extra-config';
import './component/paypal-v2-extra-config';
import './component/wero-extra-config';

Shopware.Module.register('payone-payment_profile', {
    type: 'plugin',
    name: 'PayonePaymentProfile',
    title: 'payone-commerce-platform.payment-profile.list.title',
    description: 'payone-commerce-platform.payment-profile.list.description',
    icon: 'regular-credit-card',
    color: '#004069',
    entity: 'payone_commerce_platform_payment_profile',

    routes: {
        list: {
            component: 'payone-payment-profile-list',
            path: 'list',
            meta: {
                privilege: 'pcp_payment_profile.viewer',
            },
        },
        detail: {
            component: 'payone-payment-profile-detail',
            path: 'detail/:id',
            meta: {
                privilege: 'pcp_payment_profile.viewer',
            },
            redirect: {
                name: 'payone.payment_profile.detail.base',
            },
            children: {
                base: {
                    component: 'payone-payment-profile-detail-base',
                    path: 'base',
                    meta: {
                        parentPath: 'payone.payment_profile.list',
                    },
                },
                statusMapping: {
                    component: 'payone-payment-profile-detail-status-mapping',
                    path: 'status-mapping',
                    meta: {
                        parentPath: 'payone.payment_profile.list',
                    },
                },
                log: {
                    component: 'payone-payment-profile-detail-log',
                    path: 'log',
                    meta: {
                        parentPath: 'payone.payment_profile.list',
                        privilege: 'pcp_log.viewer',
                    },
                },
                webhook: {
                    component: 'payone-payment-profile-detail-webhook',
                    path: 'webhook',
                    meta: {
                        parentPath: 'payone.payment_profile.list',
                        privilege: 'pcp_log.viewer',
                    },
                },
            },
        },
        create: {
            component: 'payone-payment-profile-detail',
            path: 'create',
            meta: {
                privilege: 'pcp_payment_profile.creator',
            },
            redirect: {
                name: 'payone.payment_profile.create.base',
            },
            children: {
                base: {
                    component: 'payone-payment-profile-detail-base',
                    path: 'base',
                    meta: {
                        parentPath: 'payone.payment_profile.list',
                    },
                },
                statusMapping: {
                    component: 'payone-payment-profile-detail-status-mapping',
                    path: 'status-mapping',
                    meta: {
                        parentPath: 'payone.payment_profile.list',
                    },
                },
                log: {
                    component: 'payone-payment-profile-detail-log',
                    path: 'log',
                    meta: {
                        parentPath: 'payone.payment_profile.list',
                        privilege: 'pcp_log.viewer',
                    },
                },
                webhook: {
                    component: 'payone-payment-profile-detail-webhook',
                    path: 'webhook',
                    meta: {
                        parentPath: 'payone.payment_profile.list',
                        privilege: 'pcp_log.viewer',
                    },
                },
            },
        },
    },

    settingsItem: {
        group: 'plugins',
        to: 'payone.payment_profile.list',
        icon: 'regular-credit-card',
        label: 'payone-commerce-platform.settings-item.label',
        backgroundEnabled: false,
        privilege: 'pcp_payment_profile.viewer',
    },
});
