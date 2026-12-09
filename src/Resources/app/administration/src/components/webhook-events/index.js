import template from './template.html.twig';
import './style.scss';

const { Component, Mixin } = Shopware;

/**
 * The webhook events received in the last days, optionally only those of a payment profile's merchant. Rejected
 * webhooks (wrong key or secret) are not stored, only the last rejection from the log is shown.
 */
Component.register('payone-commerce-platform-webhook-events', {
    template,

    inject: ['PayoneCommercePlatformWebhookService'],

    mixins: [
        Mixin.getByName('notification'),
    ],

    props: {
        profileId: {
            type: String,
            required: false,
            default: null,
        },
    },

    data() {
        return {
            items: [],
            total: 0,
            page: 1,
            limit: 25,
            environment: 'all',
            retentionDays: 30,
            lastRejection: null,
            isLoading: false,
        };
    },

    computed: {
        columns() {
            return [
                {
                    property: 'receivedAt',
                    label: this.$t('payone-commerce-platform.webhook.list.column.receivedAt'),
                    allowResize: true,
                },
                {
                    property: 'type',
                    label: this.$t('payone-commerce-platform.webhook.list.column.type'),
                    allowResize: true,
                    primary: true,
                },
                {
                    property: 'environment',
                    label: this.$t('payone-commerce-platform.webhook.list.column.environment'),
                    allowResize: true,
                },
                {
                    property: 'merchantId',
                    label: this.$t('payone-commerce-platform.webhook.list.column.merchantId'),
                    allowResize: true,
                },
                {
                    property: 'eventId',
                    label: this.$t('payone-commerce-platform.webhook.list.column.eventId'),
                    allowResize: true,
                },
            ];
        },

        environmentOptions() {
            return [
                { value: 'all', label: this.$t('payone-commerce-platform.webhook.list.environmentAll') },
                { value: 'live', label: this.$t('payone-commerce-platform.log.environment.live') },
                { value: 'test', label: this.$t('payone-commerce-platform.log.environment.test') },
            ];
        },

        dateFilter() {
            return Shopware.Filter.getByName('date');
        },
    },

    created() {
        this.getList();
    },

    methods: {
        getList() {
            this.isLoading = true;

            return this.PayoneCommercePlatformWebhookService.getOverview({
                page: this.page,
                limit: this.limit,
                environment: this.environment === 'all' ? null : this.environment,
                profileId: this.profileId,
            }).then((overview) => {
                this.items         = overview.items;
                this.total         = overview.total;
                this.retentionDays = overview.retentionDays;
                this.lastRejection = overview.lastRejection;
            }).catch(() => {
                this.createNotificationError({
                    message: this.$t('payone-commerce-platform.webhook.list.loadError'),
                });
            }).finally(() => {
                this.isLoading = false;
            });
        },

        onPageChange({ page, limit }) {
            this.page  = page;
            this.limit = limit;
            this.getList();
        },

        onEnvironmentChange(environment) {
            this.environment = environment;
            this.page        = 1;
            this.getList();
        },

        onRefresh() {
            this.getList();
        },

        formatDate(date) {
            return date ? this.dateFilter(date, { hour: '2-digit', minute: '2-digit', second: '2-digit' }) : '–';
        },

        getEnvironmentVariant(environment) {
            return 'live' === environment ? 'primary' : 'neutral';
        },

        getEnvironmentLabel(environment) {
            return this.$t('payone-commerce-platform.log.environment.' + environment);
        },
    },
});
