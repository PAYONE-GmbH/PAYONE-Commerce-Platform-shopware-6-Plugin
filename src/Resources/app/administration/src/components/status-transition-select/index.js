import template from './template.html.twig';

const { Component } = Shopware;
const { Criteria }  = Shopware.Data;

Component.register('payone-commerce-platform-status-transition-select', {
    template,

    inject: ['repositoryFactory'],

    props: {
        value: {
            type: String,
            required: false,
            default: null,
        },
        name: {
            type: String,
            required: true,
        },
    },

    data() {
        return {
            transitionActions: [],
        };
    },

    computed: {
        stateMachineTransitionRepository() {
            return this.repositoryFactory.create('state_machine_transition');
        },

        options() {
            return this.transitionActions.map((action) => ({
                value: action.value,
                label: this.getTransitionActionLabel(action.value),
            }));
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
            // cancelled->open and unconfirmed->open). Deduping on the client side is correct.
            this.stateMachineTransitionRepository.search(criteria, Shopware.Context.api).then((transitions) => {
                const uniqueActionNames = [...new Set(transitions.map((transition) => transition.actionName))];

                this.transitionActions = uniqueActionNames.map((actionName) => ({
                    value: actionName,
                }));
            });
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

        onChange(value) {
            this.$emit('update:value', value);
        },
    },
});
