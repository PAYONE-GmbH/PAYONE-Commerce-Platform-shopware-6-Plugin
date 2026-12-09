import template from './template.html.twig';
import './style.scss';
import './tabs/base';
import './tabs/status-mapping';
import './tabs/log';
import './tabs/webhook';
import { INHERITED_VALUE } from '../../../../constant/inherited-value';

const { Component, Mixin } = Shopware;
const { Criteria }         = Shopware.Data;

const INHERITED_STATUS_FIELDS = [
    'statusAppointed',
    'statusCapture',
    'statusPartialCapture',
    'statusPaid',
    'statusUnderpaid',
    'statusCancelation',
    'statusRefund',
    'statusPartialRefund',
    'statusDebit',
    'statusReminder',
    'statusVauthorization',
    'statusVsettlement',
    'statusTransfer',
    'statusInvoice',
    'statusFailed',
];

Component.register('payone-payment-profile-detail', {
    template,

    inject: ['repositoryFactory', 'acl'],

    mixins: [
        Mixin.getByName('notification'),
    ],

    shortcuts: {
        'SYSTEMKEY+S': 'onClickSave',
        ESCAPE: 'onCancel',
    },

    metaInfo() {
        return {
            title: this.$createTitle(this.identifier)
        };
    },

    data() {
        return {
            profile: null,
            isLoading: false,
            isSaving: false,
            processSuccess: false,
            paymentProfileCombinationError: null,
            extraConfigErrors: {},
        };
    },

    watch: {
        'profile.paymentMethodId': {
            immediate: true,
            handler() {
                this.checkPaymentProfileCombination();
            },
        },

        'profile.salesChannelId': {
            immediate: true,
            handler() {
                if (!this.profile) {
                    return;
                }

                this.checkPaymentProfileCombination();
                this.pluginConfigStore.loadConfig(this.profile.salesChannelId);
            },
        },

        'profile.technicalName': {
            handler() {
                this.extraConfigErrors = {};
            },
        },
    },

    computed: {
        repository() {
            return this.repositoryFactory.create('payone_commerce_platform_payment_profile');
        },

        pluginConfigStore() {
            return Shopware.Store.get('payoneCommercePlatformPluginConfig');
        },

        profileId() {
            return this.$route.params.id;
        },

        isCreateMode() {
            return this.$route.name?.includes('payone.payment_profile.create') ?? false;
        },

        defaultCriteria() {
            const criteria = new Criteria();

            criteria.addAssociation('paymentMethod');

            return criteria;
        },

        smartBarTitle() {
            if (!this.profile) {
                return this.$t('payone-commerce-platform.payment-profile.detail.newTitle');
            }

            return this.profile.paymentMethod
                ? this.profile.paymentMethod.name
                : this.$t('payone-commerce-platform.payment-profile.detail.title');
        },

        canEdit() {
            return this.acl.can(this.isCreateMode ? 'pcp_payment_profile.creator' : 'pcp_payment_profile.editor');
        },

        hasExtraConfigError() {
            return Object.keys(this.extraConfigErrors).length > 0;
        },
    },

    created() {
        this.createdComponent();
    },

    methods: {
        createdComponent() {
            if (this.isCreateMode) {
                this.profile                      = this.repository.create(Shopware.Context.api);
                this.profile.paymentMethodId      = null;
                this.profile.salesChannelId       = null;
                this.profile.technicalName        = '';
                this.profile.active               = true;
                this.profile.authorizationMethod  = INHERITED_VALUE;
                this.profile.provideNarrativeText = null;
                this.profile.merchantId           = INHERITED_VALUE;
                this.profile.apiKey               = INHERITED_VALUE;
                this.profile.apiSecret            = INHERITED_VALUE;
                this.profile.testApiKey           = INHERITED_VALUE;
                this.profile.testApiSecret        = INHERITED_VALUE;
                this.profile.extraConfig          = null;

                INHERITED_STATUS_FIELDS.forEach((field) => {
                    this.profile[field] = INHERITED_VALUE;
                });

                this.pluginConfigStore.loadConfig(this.profile.salesChannelId);
            } else {
                this.loadProfile();
            }
        },

        loadProfile(id = this.profileId) {
            this.isLoading = true;

            this.repository.get(id, Shopware.Context.api, this.defaultCriteria).then((entity) => {
                this.profile   = entity;
                this.isLoading = false;

                this.pluginConfigStore.loadConfig(this.profile.salesChannelId);
            }).catch(() => {
                this.isLoading = false;
                this.createNotificationError({
                    message: this.$t('payone-commerce-platform.payment-profile.detail.loadError'),
                });
            });
        },

        async checkPaymentProfileCombination() {
            if (!this.profile || !this.profile.paymentMethodId) {
                this.paymentProfileCombinationError = null;

                return false;
            }

            const criteria = new Criteria();

            criteria.addFilter(Criteria.equals('paymentMethodId', this.profile.paymentMethodId));
            criteria.addFilter(Criteria.equals('salesChannelId', this.profile.salesChannelId));

            try {
                const existingProfiles = await this.repository.search(criteria, Shopware.Context.api);

                const hasConflict = existingProfiles
                    .filter((existingProfile) => existingProfile.id !== this.profile.id)
                    .length > 0;

                this.paymentProfileCombinationError = hasConflict
                    ? { detail: this.$t('payone-commerce-platform.payment-profile.detail.messageCombinationExists') }
                    : null;

                return hasConflict;
            } catch {
                this.paymentProfileCombinationError = null;

                this.createNotificationError({
                    message: this.$t('payone-commerce-platform.payment-profile.detail.messageCombinationCheckError'),
                });

                return true;
            }
        },

        async onClickSave() {
            if (!this.canEdit) {
                return;
            }

            const errorMessages = [];

            if (!this.profile.paymentMethodId) {
                errorMessages.push(this.$t('payone-commerce-platform.payment-profile.detail.messageSaveValidation'));
            }

            if (await this.checkPaymentProfileCombination()) {
                errorMessages.push(this.$t('payone-commerce-platform.payment-profile.detail.messageCombinationExists'));
            }

            if (!await this.validateExtraConfig()) {
                errorMessages.push(this.$t('payone-commerce-platform.payment-profile.detail.messageExtraConfigValidation'));
            }

            if (errorMessages.length > 0) {
                this.createNotificationError({
                    message: 1 === errorMessages.length
                        ? errorMessages[0]
                        : this.$t('payone-commerce-platform.payment-profile.detail.messageMultipleErrors'),
                });

                return;
            }

            this.isSaving = true;

            try {
                await this.repository.save(this.profile, Shopware.Context.api);

                this.processSuccess = true;
                this.isSaving       = false;

                this.createNotificationSuccess({
                    message: this.$t('payone-commerce-platform.payment-profile.detail.messageSaveSuccess'),
                });

                // Also after creating: the saved entity is still marked as new, which keeps the certificate upload hidden.
                this.loadProfile(this.profile.id);
            } catch (exception) {
                this.isSaving = false;
                this.createNotificationError({
                    message: exception.message || this.$t('payone-commerce-platform.payment-profile.detail.messageSaveError'),
                });
            }
        },

        saveFinish() {
            this.processSuccess = false;

            if (this.isCreateMode) {
                this.$router.push({
                    name:   'payone.payment_profile.detail',
                    params: { id: this.profile.id },
                });
            }
        },

        onCancel() {
            this.$router.push({ name: 'payone.payment_profile.list' });
        },

        resolveExtraConfigComponentName(technicalName) {
            const suffix = technicalName.replace(/^pcp_/, '').replace(/_/g, '-');

            return `payone-commerce-platform-${suffix}-extra-config`;
        },

        async validateExtraConfig() {
            this.extraConfigErrors = {};

            if (!this.profile.technicalName) {
                return true;
            }

            const componentName = this.resolveExtraConfigComponentName(this.profile.technicalName);
            const resolver      = Shopware.Component.getComponentRegistry().get(componentName);

            if (!resolver) {
                this.profile.extraConfig = null;

                return true;
            }

            const config = await resolver();

            if (!config || 'function' !== typeof config.validateExtraConfig) {
                return true;
            }

            this.extraConfigErrors = config.validateExtraConfig(this.profile.extraConfig ?? {});

            return 0 === Object.keys(this.extraConfigErrors).length;
        },
    },
});
