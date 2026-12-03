import template from './template.html.twig';
import './style.scss';

const { Component, Mixin } = Shopware;
const { Criteria }         = Shopware.Data;

Component.register('payone-commerce-platform-payment-method-profiles', {
    template,

    inject: ['repositoryFactory', 'PayoneCommercePlatformTestConnectionService', 'acl'],

    mixins: [
        Mixin.getByName('notification'),
    ],

    props: {
        paymentMethodId: {
            type: String,
            required: true,
        },
    },

    data() {
        return {
            items: null,
            total: 0,
            page: 1,
            limit: 25,
            term: '',
            sortBy: 'createdAt',
            sortDirection: 'DESC',
            naturalSorting: false,
            isLoading: false,
            testResults: {},
            selection: null,
            selectionCount: 0,
            deleteButtonDisabled: true,
            showMassDeleteModal: false,
            showDeleteModal: false,
        };
    },

    computed: {
        repository() {
            return this.repositoryFactory.create('payone_commerce_platform_payment_profile');
        },

        criteria() {
            const criteria = new Criteria(this.page, this.limit);

            criteria.addFilter(Criteria.equals('paymentMethodId', this.paymentMethodId));
            criteria.addAssociation('salesChannel');

            if ('' !== this.term) {
                criteria.addFilter(Criteria.multi('OR', [
                    Criteria.contains('technicalName', this.term),
                    Criteria.contains('salesChannel.name', this.term),
                ]));
            }

            criteria.addSorting(Criteria.sort(this.sortBy, this.sortDirection, this.naturalSorting));

            return criteria;
        },

        columns() {
            return [
                {
                    property: 'salesChannel',
                    dataIndex: 'salesChannelId',
                    label: this.$t('payone-commerce-platform.payment-method.payment-method-profiles.column.salesChannel'),
                    primary: true,
                    allowResize: true,
                },
                {
                    property: 'active',
                    label: this.$t('payone-commerce-platform.payment-method.payment-method-profiles.column.active'),
                    allowResize: true,
                },
                {
                    property: 'createdAt',
                    dataIndex: 'createdAt',
                    label: this.$t('payone-commerce-platform.payment-method.payment-method-profiles.column.createdAt'),
                    allowResize: true,
                },
            ];
        },
    },

    created() {
        this.getList();
    },

    methods: {
        getList() {
            this.isLoading = true;

            this.repository.search(this.criteria, Shopware.Context.api).then((items) => {
                this.items     = items;
                this.total     = items.total;
                this.isLoading = false;

                return items;
            }).catch(() => {
                this.isLoading = false;
            });
        },

        onTermChanged(term) {
            this.term = term;
            this.page = 1;

            this.getList();
        },

        onSortColumn(column) {
            if (this.sortBy === column.dataIndex) {
                this.sortDirection = 'ASC' === this.sortDirection ? 'DESC' : 'ASC';
            } else {
                this.naturalSorting = column.naturalSorting ?? false;
                this.sortBy         = column.dataIndex;
                this.sortDirection  = 'ASC';
            }

            this.getList();
        },

        onPageChange({ page, limit }) {
            this.page  = page;
            this.limit = limit;

            this.getList();
        },

        onGridSelectionChanged(selection, selectionCount) {
            this.selection            = selection;
            this.selectionCount       = selectionCount;
            this.deleteButtonDisabled = selectionCount <= 0;
        },

        onNavigateToList() {
            this.$router.push({ name: 'payone.payment_profile.list' });
        },

        onMassDelete() {
            this.showMassDeleteModal = true;
        },

        onDelete(id) {
            this.showDeleteModal = id;
        },

        onCloseDeleteModal() {
            this.showDeleteModal     = false;
            this.showMassDeleteModal = false;
        },

        onConfirmDelete(item) {
            this.repository.delete(item.id, Shopware.Context.api).then(() => {
                this.onCloseDeleteModal();
                this.getList();
            });
        },

        onDeleteProfiles() {
            if (!this.selection) {
                this.onCloseDeleteModal();

                return;
            }

            const ids = Object.keys(this.selection);

            this.repository.syncDeleted(ids, Shopware.Context.api).then(() => {
                this.selection = null;
                this.onCloseDeleteModal();
                this.getList();
            });
        },

        getSalesChannelLabel(item) {
            if (!item.salesChannelId) {
                return this.$t('payone-commerce-platform.payment-profile.list.allSalesChannels');
            }

            return item.salesChannel ? item.salesChannel.name : item.salesChannelId;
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
