import template from './template.html.twig';

const { Component } = Shopware;
const { Criteria }  = Shopware.Data;

Component.register('payone-payment-profile-detail-log', {
    template,

    inheritAttrs: false,

    inject: ['repositoryFactory'],

    props: {
        profile: {
            type: Object,
            required: true,
        },
    },

    data() {
        return {
            logEntries: null,
            total: 0,
            isLoading: false,
        };
    },

    computed: {
        repository() {
            return this.repositoryFactory.create('payone_commerce_platform_log');
        },

        defaultCriteria() {
            const criteria = new Criteria();

            criteria.addFilter(Criteria.equals('paymentMethodId', this.profile.paymentMethodId));
            criteria.addSorting(Criteria.sort('createdAt', 'DESC'));

            return criteria;
        },

        columns() {
            return [
                {
                    property: 'level',
                    label: this.$t('payone-commerce-platform.log.list.column.level'),
                    allowResize: true,
                },
                {
                    property: 'message',
                    label: this.$t('payone-commerce-platform.log.list.column.message'),
                    allowResize: true,
                    multiLine: true,
                    width: '600px',
                },
                {
                    property: 'createdAt',
                    label: this.$t('payone-commerce-platform.log.list.column.createdAt'),
                    allowResize: true,
                },
            ];
        },
    },

    created() {
        this.createdComponent();
    },

    methods: {
        createdComponent() {
            this.loadLogEntries();
        },

        loadLogEntries() {
            this.isLoading = true;

            this.repository.search(this.defaultCriteria, Shopware.Context.api).then((items) => {
                this.logEntries = items;
                this.total      = items.total;
                this.isLoading  = false;
            }).catch(() => {
                this.isLoading = false;
            });
        },

        getLevelVariant(level) {
            if (level >= 400) {
                return 'danger';
            }

            if (level >= 300) {
                return 'warning';
            }

            if (level >= 200) {
                return 'info';
            }

            return 'neutral';
        },

        getLevelLabel(level) {
            return this.$t('payone-commerce-platform.log.level.' + level);
        },
    },
});
