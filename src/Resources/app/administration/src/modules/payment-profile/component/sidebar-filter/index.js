import { INHERITED_VALUE } from '../../../../constant/inherited-value';
import template from './template.html.twig';
import './style.scss';

const { Component, Data: { Criteria } } = Shopware;

Component.register('payone-commerce-platform-payment-profile-sidebar-filter', {
    template,

    inject: ['repositoryFactory'],

    data() {
        return {
            filterCount: 0,
            filter: {
                authorizationMethod: 'none',
                active: 'none',
                paymentMethods: [],
                salesChannels: [],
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

        salesChannelRepository() {
            return this.repositoryFactory.create('sales_channel');
        },

        authorizationMethodOptions() {
            return [
                {
                    value: 'none',
                    label: this.$t('payone-commerce-platform.payment-profile.sidebar-filter.authorization-method.none'),
                },
                {
                    value: INHERITED_VALUE,
                    label: this.$t('payone-commerce-platform.authorization-method.inherit'),
                },
                {
                    value: 'preauthorization',
                    label: this.$t('payone-commerce-platform.authorization-method.preauthorization'),
                },
                {
                    value: 'authorization',
                    label: this.$t('payone-commerce-platform.authorization-method.authorization'),
                },
            ];
        },

        activeOptions() {
            return [
                {
                    value: 'none',
                    label: this.$t('payone-commerce-platform.payment-profile.sidebar-filter.active.none'),
                },
                {
                    value: 'active',
                    label: this.$t('payone-commerce-platform.payment-profile.sidebar-filter.active.active'),
                },
                {
                    value: 'inactive',
                    label: this.$t('payone-commerce-platform.payment-profile.sidebar-filter.active.inactive'),
                },
            ];
        },
    },

    methods: {
        onResetFilters() {
            this.filter = {
                authorizationMethod: 'none',
                active: 'none',
                paymentMethods: [],
                salesChannels: [],
            };

            this.onUpdateFilters();
        },

        onUpdateFilters() {
            const filters = [];

            if ('none' !== this.filter.authorizationMethod) {
                filters.push(Criteria.equals('authorizationMethod', this.filter.authorizationMethod));
            }

            if ('none' !== this.filter.active) {
                filters.push(Criteria.equals('active', 'active' === this.filter.active));
            }

            if (this.filter.paymentMethods.length > 0) {
                filters.push(Criteria.equalsAny('paymentMethodId', this.filter.paymentMethods));
            }

            if (this.filter.salesChannels.length > 0) {
                // A null salesChannelId is the global/default profile, which applies to every
                // sales channel via fallback — it must always match, regardless of the selection.
                filters.push(Criteria.multi('OR', [
                    Criteria.equalsAny('salesChannelId', this.filter.salesChannels),
                    Criteria.equals('salesChannelId', null),
                ]));
            }

            this.$emit('change', filters);
            this.filterCount = filters.length;
        },
    },
});
