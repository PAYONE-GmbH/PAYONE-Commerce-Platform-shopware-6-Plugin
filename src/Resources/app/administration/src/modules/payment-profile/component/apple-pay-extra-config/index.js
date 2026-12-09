import template from './template.html.twig';
import './style.scss';

const { Component }     = Shopware;
const { ShopwareError } = Shopware.Classes;

const MAX_DOMAIN_ASSOCIATION_LENGTH = 65536;
// Replaced by the certificate upload; removed on the next save so no old passphrase stays in the profile.
const LEGACY_CERTIFICATE_FIELDS     = ['merchantCertificatePath', 'merchantPrivateKeyPath', 'merchantPrivateKeyPassphrase'];
// Mirrors ApplePayExtraConfig::SUPPORTED_NETWORKS.
const SUPPORTED_NETWORKS            = ['visa', 'masterCard', 'girocard'];

Component.register('payone-commerce-platform-apple-pay-extra-config', {
    template,

    inject: ['PcpApplePayCertificateService'],

    props: {
        extraConfig: {
            type: Object,
            required: true,
        },
        extraConfigErrors: {
            type: Object,
            required: false,
            default: () => ({}),
        },
        // Null while the profile is not saved yet: certificate files belong to an existing profile.
        profileId: {
            type: String,
            required: false,
            default: null,
        },
    },

    data() {
        return {
            certificateStatus: null,
            certificateLoading: false,
            certificateError: null,
            privateKeyPassphrase: '',
        };
    },

    validateExtraConfig(extraConfig) {
        const errors = {};

        if (!Shopware.Service('validationService').required(extraConfig.merchantIdentifier)) {
            errors.merchantIdentifier = new ShopwareError({
                code: Shopware.Service('entityValidationService').constructor.ERROR_CODE_REQUIRED,
            });
        }

        // Mirrors ApplePayDomainAssociation: the file is served verbatim, so only printable ASCII is accepted.
        const association = extraConfig.domainAssociation ?? '';

        if (association.trim() !== '' && (association.length > MAX_DOMAIN_ASSOCIATION_LENGTH || /[^\x20-\x7e\t\r\n]/.test(association))) {
            errors.domainAssociation = new ShopwareError({
                code: 'PCP_INVALID_DOMAIN_ASSOCIATION',
                detail: Shopware.Snippet.tc('payone-commerce-platform.apple-pay-extra-config.errorDomainAssociation'),
            });
        }

        return errors;
    },

    computed: {
        certificateMerchantMismatch() {
            const certificateMerchant = this.certificateStatus?.certificate?.merchantIdentifier;

            return !!certificateMerchant
                && !!this.extraConfig.merchantIdentifier
                && certificateMerchant !== this.extraConfig.merchantIdentifier.trim();
        },

        domainAssociationUrl() {
            const domain = (this.extraConfig.domainName || '').trim() || window.location.host;

            return `https://${domain}/.well-known/apple-developer-merchantid-domain-association.txt`;
        },

        supportedNetworkOptions() {
            return [
                { value: 'visa', label: this.$t('payone-commerce-platform.apple-pay-extra-config.supported-network.visa') },
                { value: 'masterCard', label: this.$t('payone-commerce-platform.apple-pay-extra-config.supported-network.masterCard') },
                { value: 'girocard', label: this.$t('payone-commerce-platform.apple-pay-extra-config.supported-network.girocard') },
            ];
        },
    },

    watch: {
        profileId: {
            immediate: true,
            handler() {
                this.loadCertificateStatus();
            },
        },
    },

    created() {
        LEGACY_CERTIFICATE_FIELDS.forEach((field) => {
            delete this.extraConfig[field];
        });

        // Networks that are no longer offered (e.g. amex) are dropped on the next save.
        if (Array.isArray(this.extraConfig.supportedNetworks)) {
            this.extraConfig.supportedNetworks = this.extraConfig.supportedNetworks
                .filter((network) => SUPPORTED_NETWORKS.includes(network));
        }
    },

    methods: {
        loadCertificateStatus() {
            this.certificateStatus = null;

            if (!this.profileId) {
                return Promise.resolve();
            }

            return this.runCertificateAction(() => this.PcpApplePayCertificateService.status(this.profileId));
        },

        onCertificateFile(event) {
            const [file] = event.target.files;
            event.target.value = '';

            if (file && this.assertFileExtension(file, 'pem', 'certificateNotPem')) {
                this.runCertificateAction(() => this.PcpApplePayCertificateService.uploadCertificate(this.profileId, file));
            }
        },

        onPrivateKeyFile(event) {
            const [file] = event.target.files;
            event.target.value = '';

            if (file && this.assertFileExtension(file, 'key', 'privateKeyNotKey')) {
                this.runCertificateAction(
                    () => this.PcpApplePayCertificateService.uploadPrivateKey(this.profileId, file, this.privateKeyPassphrase),
                ).then(() => {
                    this.privateKeyPassphrase = '';
                });
            }
        },

        // Certificate only as .pem, private key only as .key; the backend checks the same.
        assertFileExtension(file, extension, errorCode) {
            if (file.name.toLowerCase().endsWith(`.${extension}`)) {
                return true;
            }
            this.certificateError = this.$t(`payone-commerce-platform.apple-pay-extra-config.certificate.error.${errorCode}`);

            return false;
        },

        removeCertificateFile(type) {
            this.runCertificateAction(() => this.PcpApplePayCertificateService.remove(this.profileId, type));
        },

        runCertificateAction(action) {
            this.certificateLoading = true;
            this.certificateError   = null;

            return action()
                .then((status) => {
                    this.certificateStatus = status;
                })
                .catch((error) => {
                    const code = error?.response?.data?.error || 'unknown';

                    this.certificateError = this.$t(`payone-commerce-platform.apple-pay-extra-config.certificate.error.${code}`);
                })
                .finally(() => {
                    this.certificateLoading = false;
                });
        },

        formatDate(value) {
            return Shopware.Utils.format.date(value, { hour: undefined, minute: undefined });
        },

        async onDomainAssociationFile(event) {
            const [file] = event.target.files;
            event.target.value = '';

            if (file) {
                this.extraConfig.domainAssociation = await file.text();
            }
        },
    },
});
