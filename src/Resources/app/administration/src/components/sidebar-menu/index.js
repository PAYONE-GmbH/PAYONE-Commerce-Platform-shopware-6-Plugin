import template from './template.html.twig';
import './style.scss';

const STORAGE_KEY = 'payone-commerce-platform.sidebar-collapsed';

Shopware.Component.register('payone-commerce-platform-sidebar-menu', {
    template,

    inject: ['acl'],

    data() {
        return {
            isCollapsed: localStorage.getItem(STORAGE_KEY) === 'true',
        };
    },

    computed: {
        navigationItems() {
            return [
                {
                    id: 'profiles',
                    label: this.$t('payone-commerce-platform.sidebar-menu.profiles'),
                    icon: 'regular-credit-card',
                    route: 'payone.payment_profile.list',
                    privilege: 'pcp_payment_profile.viewer',
                    activeRoutes: [
                        'payone.payment_profile.detail',
                        'payone.payment_profile.detail.base',
                        'payone.payment_profile.detail.statusMapping',
                        'payone.payment_profile.detail.log',
                        'payone.payment_profile.detail.webhook',
                        'payone.payment_profile.create',
                        'payone.payment_profile.create.base',
                        'payone.payment_profile.create.statusMapping',
                        'payone.payment_profile.create.log',
                        'payone.payment_profile.create.webhook',
                    ],
                },
                {
                    id: 'logs',
                    label: this.$t('payone-commerce-platform.sidebar-menu.logs'),
                    icon: 'regular-file-text',
                    route: 'payone.commerce_platform_log.list',
                    privilege: 'pcp_log.viewer',
                    activeRoutes: [
                        'payone.commerce_platform_log.detail',
                    ],
                },
                {
                    id: 'webhooks',
                    label: this.$t('payone-commerce-platform.sidebar-menu.webhooks'),
                    icon: 'regular-share',
                    route: 'payone.commerce_platform_webhook.list',
                    privilege: 'pcp_log.viewer',
                    activeRoutes: [],
                },
            ].filter((item) => this.acl.can(item.privilege));
        },

        toggleTitle() {
            return this.isCollapsed
                ? this.$t('payone-commerce-platform.sidebar-menu.expand')
                : this.$t('payone-commerce-platform.sidebar-menu.collapse');
        },

        toggleIcon() {
            return this.isCollapsed ? 'regular-double-chevron-right-xs' : 'regular-double-chevron-left-xs';
        },
    },

    methods: {
        isItemActive(item) {
            const currentRoute = this.$route.name;

            if (currentRoute === item.route) {
                return true;
            }

            return item.activeRoutes.some(route => currentRoute === route);
        },

        toggleCollapsed() {
            this.isCollapsed = !this.isCollapsed;
            localStorage.setItem(STORAGE_KEY, String(this.isCollapsed));
        },
    },
});
