import template from './template.html.twig';
import { INHERITED_VALUE } from '../../../../../../constant/inherited-value';
import { CONFIG_DOMAIN, cacheKey } from '../../../../../../store/plugin-config';
import { escapeHtml } from '../../../../../../constant/escape-html';

const { Component } = Shopware;
const { Criteria }  = Shopware.Data;

const CAPTURE_STATUS_FIELDS = [
    'statusCapture',
    'statusPartialCapture',
    'statusPaid',
    'statusUnderpaid',
    'statusDebit',
];

const REFUND_STATUS_FIELDS = [
    'statusRefund',
    'statusPartialRefund',
    'statusCancelation',
    'statusFailed',
];

const OTHER_STATUS_FIELDS = [
    'statusAppointed',
    'statusReminder',
    'statusVauthorization',
    'statusVsettlement',
    'statusTransfer',
    'statusInvoice',
];

Component.register('payone-payment-profile-detail-status-mapping', {
    template,

    inheritAttrs: false,

    inject: ['repositoryFactory'],

    props: {
        profile: {
            type: Object,
            required: true,
        },
        isLoading: {
            type: Boolean,
            required: true,
        },
    },

    data() {
        return {
            transitionActions: [],
        };
    },

    computed: {
        pluginConfigStore() {
            return Shopware.Store.get('payoneCommercePlatformPluginConfig');
        },

        stateMachineTransitionRepository() {
            return this.repositoryFactory.create('state_machine_transition');
        },

        statusMappingOptionsFor() {
            return (field) => {
                const resolvedValue  = this.pluginConfigValue(field);
                const resolvedLabel  = resolvedValue ? this.inheritedActionLabel(resolvedValue) : null;
                const inheritPreview = resolvedLabel
                    ? this.$t('payone-commerce-platform.payment-profile.detail.inherit-preview.currently', { value: resolvedLabel })
                    : this.$t('payone-commerce-platform.payment-profile.detail.inherit-preview.empty');

                return [
                    {
                        value: INHERITED_VALUE,
                        label: `${this.$t('payone-commerce-platform.payment-profile.detail.status-mapping.inherit')} (${inheritPreview})`,
                    },
                    ...this.transitionActions.map((action) => ({
                        value: action.value,
                        label: this.getTransitionActionLabel(action.value),
                    })),
                ];
            };
        },
    },

    created() {
        this.createdComponent();
    },

    methods: {
        createdComponent() {
            this.loadTransitionActions();
        },

        loadTransitionActions() {
            const criteria = new Criteria(1, 500);

            criteria.addAssociation('stateMachine');
            criteria.addFilter(Criteria.equals('stateMachine.technicalName', 'order_transaction.state'));

            // addGroupField() alone does not reliably dedupe here — this state machine has multiple
            // from/to transition rows sharing the same actionName (e.g. "reopen" exists for both
            // cancelled->open and unconfirmed->open), and grouping through the generic admin search
            // endpoint doesn't collapse them the way PHP-side FieldGrouping does in a real repository
            // call (confirmed against PayonePayment's old controller, which grouped server-side).
            // Deduping on the client side is correct regardless of that difference.
            this.stateMachineTransitionRepository.search(criteria, Shopware.Context.api).then((transitions) => {
                const uniqueActionNames = [...new Set(transitions.map((transition) => transition.actionName))];

                this.transitionActions = uniqueActionNames.map((actionName) => ({
                    value: actionName,
                }));
            });
        },

        statusFieldLabel(field) {
            const suffix = field.replace('status', '');

            return this.$t(`payone-commerce-platform.payment-profile.detail.status-mapping.status.${suffix.charAt(0).toLowerCase()}${suffix.slice(1)}`);
        },

        // The inherited value comes from system_config and is not limited to known actions.
        inheritedActionLabel(actionName) {
            if (this.transitionActions.some((action) => action.value === actionName)) {
                return this.getTransitionActionLabel(actionName);
            }

            return escapeHtml(actionName);
        },

        getTransitionActionLabel(actionName) {
            const snippetKey = `payone-commerce-platform.state-machine-action.${actionName}`;
            const translated = this.$t(snippetKey);

            if (translated !== snippetKey) {
                return translated;
            }

            return actionName
                .split('_')
                .map((word) => word.charAt(0).toUpperCase() + word.slice(1))
                .join(' ');
        },

        pluginConfigValue(field) {
            const values = this.pluginConfigStore.values[cacheKey(this.profile.salesChannelId)];

            return values?.[`${CONFIG_DOMAIN}.${field}`] ?? null;
        },
    },

    CAPTURE_STATUS_FIELDS,
    REFUND_STATUS_FIELDS,
    OTHER_STATUS_FIELDS,
});
