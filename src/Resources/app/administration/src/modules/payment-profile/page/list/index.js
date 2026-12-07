import template from './template.html.twig';
import './style.scss';
import { escapeHtml } from '../../../../constant/escape-html';

const { Component, Mixin } = Shopware;
const { Criteria }         = Shopware.Data;

Component.register('payone-payment-profile-list', {
    template,

    inject: ['repositoryFactory', 'PayoneCommercePlatformTestConnectionService', 'acl'],

    mixins: [
        Mixin.getByName('notification'),
        Mixin.getByName('listing'),
    ],

    metaInfo() {
        return {
            title: this.$createTitle(this.identifier)
        };
    },

    data() {
        return {
            items: null,
            total: 0,
            sortBy: 'paymentMethod.name',
            sortDirection: 'ASC',
            naturalSorting: true,
            isLoading: false,
            additionalFilters: [],
            testResults: {},
            isTestingAll: false,
        };
    },

    computed: {
        repository() {
            return this.repositoryFactory.create('payone_commerce_platform_payment_profile');
        },

        defaultCriteria() {
            const criteria = new Criteria(this.page, this.limit);
            const term     = (this.term ?? '').trim();

            criteria.addSorting(Criteria.sort(this.sortBy, this.sortDirection, this.naturalSorting));
            criteria.addAssociation('paymentMethod');
            criteria.addAssociation('salesChannel');

            if ('' !== term) {
                criteria.addFilter(Criteria.multi('OR', [
                    Criteria.contains('paymentMethod.name', term),
                    Criteria.contains('technicalName', term),
                ]));
            }

            this.additionalFilters.forEach(filter => criteria.addFilter(filter));

            return criteria;
        },

        columns() {
            return [
                {
                    property: 'paymentMethod',
                    dataIndex: 'paymentMethod.name',
                    label: this.$t('payone-commerce-platform.payment-profile.list.column.paymentMethod'),
                    primary: true,
                    allowResize: true,
                },
                {
                    property: 'technicalName',
                    label: this.$t('payone-commerce-platform.payment-profile.list.column.technicalName'),
                    routerLink: 'payone.payment_profile.detail',
                    allowResize: true,
                },
                {
                    property: 'active',
                    label: this.$t('payone-commerce-platform.payment-profile.list.column.active'),
                    allowResize: true,
                },
                {
                    property: 'authorizationMethod',
                    label: this.$t('payone-commerce-platform.payment-profile.list.column.authorizationMethod'),
                    allowResize: true,
                },
                {
                    property: 'salesChannel',
                    label: this.$t('payone-commerce-platform.payment-profile.list.column.salesChannel'),
                    allowResize: true,
                },
            ];
        },
    },

    methods: {
        // v-tooltip renders HTML, and the connection test message may one day carry text from PAYONE.
        escapeHtml(value) {
            return value ? escapeHtml(value) : '';
        },

        getList() {
            this.isLoading = true;

            this.repository.search(this.defaultCriteria, Shopware.Context.api).then((items) => {
                this.total     = items.total;
                this.items     = items;
                this.isLoading = false;

                return items;
            }).catch(() => {
                this.isLoading = false;
            });
        },

        onClickCreate() {
            this.$router.push({ name: 'payone.payment_profile.create' });
        },

        onFilterChanged(filters) {
            this.additionalFilters = filters;
            this.getList();
        },

        onRefresh() {
            this.getList();
        },

        getAuthorizationMethodLabel(authorizationMethod) {
            if (!authorizationMethod) {
                return '–';
            }

            return this.$t('payone-commerce-platform.authorization-method.' + authorizationMethod);
        },

        getSalesChannelLabel(item) {
            if (!item.salesChannelId) {
                return this.$t('payone-commerce-platform.payment-profile.list.allSalesChannels');
            }

            return item.salesChannel ? item.salesChannel.name : item.salesChannelId;
        },

        async onClickTestAll() {
            this.isTestingAll = true;
            this.items.forEach((item) => {
                this.testResults[item.id] = 'testing';
            });

            try {
                const response = await this.PayoneCommercePlatformTestConnectionService.testAllConnections();

                this.testResults = response.results;

                const results      = Object.values(response.results);
                const successCount = results.filter((result) => result.success).length;

                this.createNotificationSuccess({
                    message: this.$t('payone-commerce-platform.payment-profile.test-connection.messageAllResult', {
                        success: successCount,
                        total: results.length,
                    }),
                });
            } catch {
                this.items.forEach((item) => {
                    this.testResults[item.id] = { success: false };
                });

                this.createNotificationError({
                    message: this.$t('payone-commerce-platform.payment-profile.test-connection.messageError'),
                });
            } finally {
                this.isTestingAll = false;
            }
        },

        async onContextMenuTestConnection(item) {
            this.testResults[item.id] = 'testing';

            try {
                const result = await this.PayoneCommercePlatformTestConnectionService.testConnection({
                    paymentMethodId: item.paymentMethodId,
                    salesChannelId: item.salesChannelId,
                });

                this.testResults[item.id] = result;

                if (result.success) {
                    this.createNotificationSuccess({
                        message: this.$t('payone-commerce-platform.payment-profile.test-connection.messageSuccess'),
                    });
                } else {
                    this.createNotificationError({
                        message: result.message
                            || this.$t('payone-commerce-platform.payment-profile.test-connection.messageError'),
                    });
                }
            } catch {
                this.testResults[item.id] = { success: false };

                this.createNotificationError({
                    message: this.$t('payone-commerce-platform.payment-profile.test-connection.messageError'),
                });
            }
        },
    },
});
