import template from './template.html.twig';
import './style.scss';

const { Component, Mixin } = Shopware;
const { Criteria }         = Shopware.Data;

Component.register('payone-commerce-platform-log-list', {
    template,

    inject: ['repositoryFactory'],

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
            sortBy: 'createdAt',
            sortDirection: 'DESC',
            naturalSorting: false,
            isLoading: false,
            additionalFilters: [],
        };
    },

    computed: {
        repository() {
            return this.repositoryFactory.create('payone_commerce_platform_log');
        },

        defaultCriteria() {
            const criteria      = new Criteria(this.page, this.limit);
            const term          = (this.term ?? '').trim();
            this.naturalSorting = this.sortBy === 'createdAt';

            criteria.addSorting(Criteria.sort(this.sortBy, this.sortDirection, this.naturalSorting));
            criteria.addAssociation('paymentMethod');
            criteria.addAssociation('order');

            if ('' !== term) {
                criteria.addFilter(Criteria.multi('OR', [
                    Criteria.contains('message', term),
                    Criteria.contains('paymentMethod.name', term),
                    Criteria.contains('order.orderNumber', term),
                ]));
            }

            this.additionalFilters.forEach(filter => criteria.addFilter(filter));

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
                    primary: true,
                    multiLine: true,
                    width: '400px',
                },
                {
                    property: 'paymentMethod',
                    dataIndex: 'paymentMethod.name',
                    label: this.$t('payone-commerce-platform.log.list.column.paymentMethod'),
                    allowResize: true,
                },
                {
                    property: 'order',
                    dataIndex: 'order.orderNumber',
                    label: this.$t('payone-commerce-platform.log.list.column.order'),
                    allowResize: true,
                },
                {
                    property: 'type',
                    label: this.$t('pcpAdmin.logType'),
                    allowResize: true,
                },
                {
                    property: 'environment',
                    label: this.$t('payone-commerce-platform.log.list.column.environment'),
                    allowResize: true,
                },
                {
                    property: 'channel',
                    label: this.$t('payone-commerce-platform.log.list.column.channel'),
                    allowResize: true,
                    visible: false,
                },
                {
                    property: 'createdAt',
                    dataIndex: 'createdAt',
                    label: this.$t('payone-commerce-platform.log.list.column.createdAt'),
                    allowResize: true,
                },
            ];
        },

        dateFilter() {
            return Shopware.Filter.getByName('date');
        },
    },

    methods: {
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

        onFilterChanged(filters) {
            this.additionalFilters = filters;
            this.getList();
        },

        onRefresh() {
            this.getList();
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

        getEnvironmentVariant(environment) {
            return 'live' === environment ? 'primary' : 'neutral';
        },

        getEnvironmentLabel(environment) {
            return this.$t('payone-commerce-platform.log.environment.' + environment);
        },

        getShortId(id) {
            if (!id) {
                return '–';
            }

            return id.substring(0, 8);
        },
    },
});
