const ApiService = Shopware.Classes.ApiService;

// Only ever receives the certificate status; certificate and key go one way, from the admin to the shop.
class PcpApplePayCertificateService extends ApiService {
    constructor(httpClient, loginService) {
        super(httpClient, loginService, 'payone-commerce-platform');
    }

    status(profileId) {
        return this.httpClient
            .get(this.url(profileId), { headers: this.getBasicHeaders() })
            .then(ApiService.handleResponse);
    }

    uploadCertificate(profileId, file) {
        return this.upload(`${this.url(profileId)}/certificate`, file);
    }

    uploadPrivateKey(profileId, file, passphrase) {
        return this.upload(`${this.url(profileId)}/private-key`, file, { passphrase });
    }

    remove(profileId, type) {
        return this.httpClient
            .delete(`${this.url(profileId)}/${type}`, { headers: this.getBasicHeaders() })
            .then(ApiService.handleResponse);
    }

    upload(url, file, fields = {}) {
        const data = new FormData();
        data.append('file', file);
        Object.entries(fields).forEach(([key, value]) => data.append(key, value));

        // The browser sets the multipart boundary itself.
        const headers = { ...this.getBasicHeaders() };
        delete headers['Content-Type'];

        return this.httpClient
            .post(url, data, { headers })
            .then(ApiService.handleResponse);
    }

    url(profileId) {
        return `_action/${this.getApiBasePath()}/apple-pay-certificate/${profileId}`;
    }
}

Shopware.Application.addServiceProvider('PcpApplePayCertificateService', (container) => {
    const init = Shopware.Application.getContainer('init');

    return new PcpApplePayCertificateService(init.httpClient, container.loginService);
});