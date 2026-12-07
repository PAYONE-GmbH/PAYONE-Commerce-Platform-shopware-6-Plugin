import template from './template.html.twig';

const { Component, Mixin } = Shopware;

Component.register('payone-commerce-platform-test-connection-button', {
    template,

    inject: ['PayoneCommercePlatformTestConnectionService'],

    mixins: [
        Mixin.getByName('notification'),
    ],

    props: {
        merchantId: {
            type: String,
            required: false,
            default: '',
        },
        apiKey: {
            type: String,
            required: false,
            default: '',
        },
        apiSecret: {
            type: String,
            required: false,
            default: '',
        },
        environment: {
            type: String,
            required: false,
            default: 'live',
        },
        paymentMethodId: {
            type: String,
            required: false,
            default: null,
        },
        salesChannelId: {
            type: String,
            required: false,
            default: null,
        },
    },

    data() {
        return {
            isTesting: false,
        };
    },

    methods: {
        // One instance always tests the one environment it was given (each credentials fieldset gets
        // its own instance) — the apiKey/apiSecret props are already the pair matching that environment.
        async onClick() {
            this.isTesting = true;

            try {
                const result = await this.PayoneCommercePlatformTestConnectionService.testConnection({
                    merchantId: this.merchantId,
                    apiKey: this.apiKey,
                    apiSecret: this.apiSecret,
                    paymentMethodId: this.paymentMethodId,
                    salesChannelId: this.salesChannelId,
                    environment: this.environment,
                });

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

                this.$emit('tested', result);
            } catch {
                this.createNotificationError({
                    message: this.$t('payone-commerce-platform.payment-profile.test-connection.messageError'),
                });
            } finally {
                this.isTesting = false;
            }
        },
    },
});
