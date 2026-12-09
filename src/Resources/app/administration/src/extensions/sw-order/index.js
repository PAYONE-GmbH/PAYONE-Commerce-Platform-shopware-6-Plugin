import template from './template.html.twig';
import tabTemplate from './tab.html.twig';
import './style.scss';

const { Criteria } = Shopware.Data;

const API_LOG_TYPES = ['api_request', 'aftersales'];
const STATUS_LOG_TYPES = ['webhook', 'status_sync'];
const LOG_LIMIT = 50;

Shopware.Component.override('sw-order-detail', {
    template,

    computed: {
        orderDetailTabs() {
            const tabs = this.$super('orderDetailTabs');

            return [
                ...tabs,
                {
                    name: 'sw.order.detail.pcp',
                    label: this.$t('pcpAdmin.title'),
                    onClick: () => this.$router.push({
                        name: 'sw.order.detail.pcp',
                        params: { id: this.$route.params.id },
                    }),
                },
            ];
        },
    },
});

Shopware.Component.register('pcp-order-tab', {
    template: tabTemplate,
    inject: ['PcpPaymentService', 'repositoryFactory', 'acl'],
    mixins: [Shopware.Mixin.getByName('notification')],

    data() {
        return {
            transactions: [],
            logs: [],
            loading: false,
            selected: null,
            action: '',
            dialogItems: [],
            reason: '',
            final: false,
            refundAmount: null,
            executionFlowAccepted: false,
            operationId: null,
        };
    },

    computed: {
        logRepository() {
            return this.repositoryFactory.create('payone_commerce_platform_log');
        },

        apiLogs() {
            return this.logs.filter((log) => API_LOG_TYPES.includes(log.type));
        },

        statusLogs() {
            return this.logs.filter((log) => STATUS_LOG_TYPES.includes(log.type));
        },

        hasOperations() {
            return this.transactions.some((transaction) => (
                transaction.operations.length > 0 || transaction.automaticOperations.length > 0
            ));
        },

        operationRows() {
            return this.transactions.flatMap((transaction) => [
                ...transaction.operations.map((operation) => ({
                    ...operation,
                    id: `manual-${operation.id}`,
                    source: 'manual',
                    transactionMethod: transaction.method,
                })),
                ...transaction.automaticOperations.map((operation) => ({
                    ...operation,
                    id: `automatic-${operation.id}`,
                    source: 'automatic',
                    transactionMethod: transaction.method,
                })),
            ]);
        },

        apiLogColumns() {
            return [
                {
                    property: 'message',
                    label: this.$t('pcpAdmin.logs.message'),
                    primary: true,
                    multiLine: true,
                },
                {
                    property: 'type',
                    label: this.$t('pcpAdmin.logs.type'),
                    width: '150px',
                },
                {
                    property: 'environment',
                    label: this.$t('pcpAdmin.environment'),
                    width: '120px',
                },
                {
                    property: 'createdAt',
                    label: this.$t('pcpAdmin.logs.date'),
                    width: '180px',
                },
            ];
        },

        statusLogColumns() {
            return [
                {
                    property: 'message',
                    label: this.$t('pcpAdmin.logs.message'),
                    primary: true,
                    multiLine: true,
                },
                {
                    property: 'type',
                    label: this.$t('pcpAdmin.logs.type'),
                    width: '150px',
                },
                {
                    property: 'createdAt',
                    label: this.$t('pcpAdmin.logs.date'),
                    width: '180px',
                },
            ];
        },

        operationColumns() {
            return [
                {
                    property: 'transactionMethod',
                    label: this.$t('pcpAdmin.paymentMethod'),
                },
                {
                    property: 'operation',
                    label: this.$t('pcpAdmin.operations.operation'),
                },
                {
                    property: 'source',
                    label: this.$t('pcpAdmin.operations.source'),
                    width: '140px',
                },
                {
                    property: 'state',
                    label: this.$t('pcpAdmin.status'),
                    width: '140px',
                },
                {
                    property: 'created_at',
                    label: this.$t('pcpAdmin.logs.date'),
                    width: '180px',
                },
            ];
        },

        itemColumns() {
            return [
                {
                    property: 'label',
                    label: this.$t('pcpAdmin.dialog.columns.product'),
                    rawData: true,
                    multiLine: true,
                },
                {
                    property: 'quantity',
                    label: this.$t('pcpAdmin.dialog.columns.quantity'),
                    rawData: true,
                    width: '150px',
                },
                {
                    property: 'unitPrice',
                    label: this.$t('pcpAdmin.dialog.columns.price'),
                    rawData: true,
                    align: 'right',
                    width: '120px',
                },
            ];
        },

        isExecutionRefund() {
            return this.selected?.flow === 'execution' && this.action === 'refund';
        },

        /** PAYONE accepts carts with discount lines only as a whole in Order Management. */
        fullOnly() {
            return !!this.selected && this.selected.flow !== 'execution' && this.hasDiscount(this.selected);
        },

        selectedQuantities() {
            return Object.fromEntries(
                this.dialogItems
                    .filter((item) => item.selected && item.quantity > 0)
                    .map((item) => [item.id, item.quantity]),
            );
        },

        hasSelection() {
            return Object.keys(this.selectedQuantities).length > 0;
        },

        dialogAmounts() {
            const amounts = this.selected?.snapshot.amounts || {};
            const collected = amounts.collected || 0;
            const done = {
                capture: collected + (amounts.refunded || 0) + (amounts.chargeback || 0),
                refund: amounts.refunded || 0,
                cancel: amounts.cancelled || 0,
            };

            return {
                done: done[this.action] || 0,
                remaining: this.action === 'refund' ? collected : amounts.open || 0,
            };
        },

        /** Amount in minor units that the selected positions stand for. */
        selectionAmount() {
            if (this.fullOnly) {
                return this.dialogAmounts.remaining;
            }

            if (this.isExecutionRefund) {
                return this.refundCents();
            }

            return this.dialogItems
                .filter((item) => this.selectedQuantities[item.id])
                .reduce((sum, item) => sum + item.unitPrice * item.quantity, 0);
        },

        refundAmountValid() {
            if (!this.isExecutionRefund) {
                return true;
            }
            const cents = this.refundCents();

            return cents > 0 && cents <= this.refundableAmount(this.selected);
        },

        canExecuteSelection() {
            return !this.loading && this.hasSelection && this.refundAmountValid;
        },
    },

    watch: {
        // The tab component is reused when the admin navigates from one order to another.
        '$route.params.id'(orderId, previousOrderId) {
            if (orderId && orderId !== previousOrderId) {
                this.selected = null;
                this.transactions = [];
                this.logs = [];
                this.load();
            }
        },

        dialogItems: {
            handler() {
                if (this.isExecutionRefund) {
                    this.refundAmount = this.hasSelection ? this.suggestedRefund(this.selected) / 100 : null;
                }
            },
            deep: true,
        },
    },

    created() {
        this.load();
    },

    methods: {
        async load() {
            const orderId = this.$route.params.id;
            // Answers for an order the admin has already left must not overwrite the current one.
            const isCurrent = () => orderId === this.$route.params.id;
            this.loading = true;

            try {
                const response = await this.PcpPaymentService.detail(orderId);
                let logs;

                try {
                    logs = this.acl.can('pcp_log.viewer') ? await this.loadLogs(orderId) : [];
                } catch {
                    logs = [];
                }

                if (isCurrent()) {
                    this.transactions = response.transactions;
                    this.logs = logs;
                }
            } catch {
                if (isCurrent()) {
                    this.createNotificationError({ message: this.$t('pcpAdmin.loadFailed') });
                }
            } finally {
                if (isCurrent()) {
                    this.loading = false;
                }
            }
        },

        async loadLogs(orderId) {
            // One search per card: with a shared limit the many API entries push the status entries out.
            const results = await Promise.all([API_LOG_TYPES, STATUS_LOG_TYPES].map((types) => {
                const criteria = new Criteria(1, LOG_LIMIT);
                criteria.addFilter(Criteria.equals('orderId', orderId));
                criteria.addFilter(Criteria.equalsAny('type', types));
                criteria.addSorting(Criteria.sort('createdAt', 'DESC'));

                return this.logRepository.search(criteria, Shopware.Context.api);
            }));

            return results.flatMap((result) => [...result]);
        },

        async refresh(transaction) {
            this.loading = true;

            try {
                await this.PcpPaymentService.refresh(transaction.transactionId);
                await this.load();
            } catch {
                this.createNotificationError({ message: this.$t('pcpAdmin.refreshFailed') });
            } finally {
                this.loading = false;
            }
        },

        open(transaction, action) {
            this.selected = transaction;
            this.action = action;
            this.dialogItems = this.itemsFor(transaction, action);
            this.reason = '';
            this.final = false;
            this.executionFlowAccepted = false;
            // Left empty on purpose: a prefilled full amount is refunded by a single click.
            this.refundAmount = null;
            this.operationId = crypto.randomUUID().replaceAll('-', '');
        },

        /** Rows of the item grid; quantities start at the maximum and count once a row is selected. */
        itemsFor(transaction, action) {
            if (action === 'pause') {
                return [];
            }
            const productNumbers = Object.fromEntries(
                (transaction.snapshot.requestedItems || []).map((item) => [item.id, item.productNumber]),
            );
            const refunded = transaction.refundedQuantities || {};

            return (transaction.snapshot.items || [])
                .filter((item) => item.type !== 'DISCOUNT')
                .map((item) => {
                    const max = transaction.flow === 'execution'
                        ? Math.max(0, item.quantity - (refunded[item.id] || 0))
                        : this.eligible(item, action);

                    return {
                        id: item.id,
                        label: item.label || item.id,
                        productNumber: productNumbers[item.id] || null,
                        unitPrice: item.unitPrice,
                        quantity: max,
                        max,
                        selected: false,
                    };
                });
        },

        updateSelection(selection) {
            const ids = Object.keys(selection);

            this.dialogItems.forEach((item) => {
                item.selected = ids.includes(item.id);
            });
        },

        eligible(item, action = this.action) {
            const eligibleState = action === 'refund' ? 'DELIVERED' : 'ORDERED';

            return (item.statuses || [])
                .filter((status) => status.status === eligibleState)
                .reduce((total, status) => total + (status.quantity || 0), 0);
        },

        refundableAmount(transaction) {
            return Math.max(0, transaction.snapshot.amounts?.collected || 0);
        },

        /**
         * Sum of the selected items, each reduced by its proportional share of the cart discounts,
         * so that refunding every item refunds exactly what was paid.
         */
        suggestedRefund(transaction) {
            const lines = transaction.snapshot.items || [];
            const total = (discount) => lines
                .filter((item) => (item.type === 'DISCOUNT') === discount)
                .reduce((sum, item) => sum + item.unitPrice * item.quantity, 0);
            const gross = total(false);
            const factor = gross > 0 ? (gross - total(true)) / gross : 1;
            const selected = lines.reduce(
                (sum, item) => sum + item.unitPrice * (this.selectedQuantities[item.id] || 0),
                0,
            );

            return Math.min(Math.round(selected * factor), this.refundableAmount(transaction));
        },

        refundCents() {
            return Math.round(Number(this.refundAmount || 0) * 100);
        },

        hasDiscount(transaction) {
            return (transaction.snapshot.items || []).some((item) => item.type === 'DISCOUNT');
        },

        money(value, currency) {
            return new Intl.NumberFormat(
                Shopware.Context.app.systemLocale || 'de-DE',
                {
                    style: 'currency',
                    currency,
                },
            ).format(value / 100);
        },

        paymentMethodLabel(technicalName) {
            // Each payment method brings its label as pcpAdmin.paymentMethods.<technical name>.
            const snippet = `pcpAdmin.paymentMethods.${technicalName}`;
            const label = this.$t(snippet);

            return label === snippet ? technicalName : label;
        },

        environmentLabel(environment) {
            return this.$t(`pcpAdmin.environments.${environment}`);
        },

        flowLabel(flow) {
            return this.$t(`pcpAdmin.flows.${flow}`);
        },

        stateVariant(state) {
            const variants = {
                paid: 'success',
                authorized: 'info',
                paid_partially: 'info',
                refunded: 'neutral',
                refunded_partially: 'neutral',
                cancelled: 'neutral',
                failed: 'danger',
                rejected: 'danger',
                chargeback: 'danger',
            };

            return variants[state] || 'warning';
        },

                stateLabel(state) {
            if (!state) {
                return '–';
            }
            const key = `pcpAdmin.states.${state}`;

            return this.$te(key) ? this.$t(key) : state.toUpperCase();
        },

        logTypeLabel(type) {
            return this.$t(`pcpAdmin.logTypes.${type}`);
        },

        operationSourceLabel(source) {
            return this.$t(`pcpAdmin.operations.sources.${source}`);
        },

        unresolved(transaction) {
            const unresolvedStates = ['started', 'accepted', 'unknown'];

            return (transaction.operations || []).some(
                (operation) => unresolvedStates.includes(operation.state),
            );
        },

        /**
         * Without a selection, Order Management processes every remaining position. Amount-based refunds
         * still name the positions, so their quantities count against later refunds.
         */
        async execute(full = false) {
            this.loading = true;

            let items = full ? {} : this.selectedQuantities;

            if (full && this.isExecutionRefund) {
                items = Object.fromEntries(
                    this.dialogItems.filter((item) => item.max > 0).map((item) => [item.id, item.max]),
                );
            }
            const payload = {
                operationId: this.operationId,
                items,
                final: this.final,
                reason: this.reason,
                acceptExecutionFlow: this.executionFlowAccepted,
            };

            if (this.isExecutionRefund) {
                payload.refundAmount = full ? this.dialogAmounts.remaining : this.refundCents();
            }

            try {
                await this.PcpPaymentService.execute(
                    this.selected.transactionId,
                    this.action,
                    payload,
                );
                this.selected = null;
                await this.load();
                this.createNotificationSuccess({ message: this.$t('pcpAdmin.operationAccepted') });
            } catch (error) {
                const status = error?.response?.status;

                if (status === 400) {
                    this.createNotificationError({ message: this.$t('pcpAdmin.operationInvalid') });
                } else if (status === 422) {
                    // The rejected operation is final; a retry is a new operation.
                    this.operationId = crypto.randomUUID().replaceAll('-', '');
                    this.createNotificationError({ message: this.$t('pcpAdmin.operationRejected') });
                } else {
                    // Keep the same operation ID on retry; ambiguous requests must never be charged twice.
                    this.createNotificationError({ message: this.$t('pcpAdmin.operationUnresolved') });
                }
                await this.load();
            } finally {
                this.loading = false;
            }
        },
    },
});

Shopware.Module.register('pcp-order-integration', {
    type: 'plugin',
    name: 'pcp-order-integration',
    title: 'pcpAdmin.title',

    routeMiddleware(next, route) {
        if (route.name !== 'sw.order.detail') {
            next(route);
            return;
        }

        const routeExists = route.children.some(
            (child) => child.name === 'sw.order.detail.pcp',
        );

        if (!routeExists) {
            route.children.push({
                name: 'sw.order.detail.pcp',
                path: 'pcp',
                component: 'pcp-order-tab',
                meta: {
                    parentPath: 'sw.order.index',
                    privilege: 'order.viewer',
                },
            });
        }

        next(route);
    },
});
