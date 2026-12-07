const ApiService = Shopware.Classes.ApiService;

class PcpPaymentService extends ApiService {
    constructor(httpClient, loginService) {
        super(httpClient, loginService, 'payone-commerce-platform');
    }

    detail(orderId) {
        return this.httpClient
            .get(
                `_action/${this.getApiBasePath()}/order/${orderId}`,
                { headers: this.getBasicHeaders() },
            )
            .then(ApiService.handleResponse);
    }

    refresh(transactionId) {
        return this.httpClient
            .post(
                `_action/${this.getApiBasePath()}/transaction/${transactionId}/refresh`,
                {},
                { headers: this.getBasicHeaders() },
            )
            .then(ApiService.handleResponse);
    }

    execute(transactionId, action, payload) {
        return this.httpClient
            .post(
                `_action/${this.getApiBasePath()}/transaction/${transactionId}/${action}`,
                payload,
                { headers: this.getBasicHeaders() },
            )
            .then(ApiService.handleResponse);
    }
}

Shopware.Application.addServiceProvider('PcpPaymentService', (container) => {
    const init = Shopware.Application.getContainer('init');

    return new PcpPaymentService(init.httpClient, container.loginService);
});
