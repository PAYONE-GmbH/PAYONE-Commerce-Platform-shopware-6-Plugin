import template from './template.html.twig';
import './style.scss';

const { Component, Data: { Criteria } } = Shopware;

Component.register('payone-commerce-platform-log-sidebar-filter', {
    template,

    inject: ['repositoryFactory'],

    data() {
        return {
            filterCount: 0,
            filter: {
                level: 'none',
                environment: 'none',
                type: 'none',
                paymentMethods: [],
                orders: [],
            },
        };
    },

    computed: {
        paymentMethodRepository() {
            return this.repositoryFactory.create('payment_method');
        },

        paymentMethodCriteria() {
            const criteria = new Criteria();

            criteria.addFilter(Criteria.contains('technicalName', 'pcp_'));

            return criteria;
        },

        orderRepository() {
            return this.repositoryFactory.create('order');
        },

        levelOptions() {
            const levels  = [100, 200, 250, 300, 400, 500, 550, 600];
            const options = [
                {
                    value: 'none',
                    label: this.$t('payone-commerce-platform.log.sidebar-filter.level.none'),
                },
            ];

            levels.forEach(level => {
                options.push({
                    value: level,
                    label: this.$t('payone-commerce-platform.log.level.' + level),
                });
            });

            return options;
        },

        typeOptions() {
            return ['none', 'api_request', 'webhook', 'status_sync', 'aftersales', 'configuration', 'general'].map(value => ({ value, label: this.$t('pcpAdmin.logTypes.' + value) }));
        },

        environmentOptions() {
            return [
                {
                    value: 'none',
                    label: this.$t('payone-commerce-platform.log.sidebar-filter.environment.none'),
                },
                {
                    value: 'live',
                    label: this.$t('payone-commerce-platform.log.environment.live'),
                },
                {
                    value: 'test',
                    label: this.$t('payone-commerce-platform.log.environment.test'),
                },
            ];
        },
    },

    methods: {
        onResetFilters() {
            this.filter = {
                level: 'none',
                environment: 'none',
                type: 'none',
                paymentMethods: [],
                orders: [],
            };

            this.onUpdateFilters();
        },

        onUpdateFilters() {
            const filters = [];

            if (this.filter.level !== 'none') {
                filters.push(Criteria.equals('level', parseInt(this.filter.level)));
            }

            if (this.filter.environment !== 'none') {
                filters.push(Criteria.equals('environment', this.filter.environment));
            }

            if (this.filter.type !== 'none') filters.push(Criteria.equals('type', this.filter.type));

            if (this.filter.paymentMethods.length > 0) {
                filters.push(Criteria.equalsAny('paymentMethodId', this.filter.paymentMethods));
            }

            if (this.filter.orders.length > 0) {
                filters.push(Criteria.equalsAny('orderId', this.filter.orders));
            }

            this.$emit('change', filters);
            this.filterCount = filters.length;
        },
    },
});
