const { Application } = Shopware;
const ApiService      = Shopware.Classes.ApiService;

class TestConnectionService extends ApiService {
    constructor(httpClient, loginService, apiEndpoint = 'payone-commerce-platform') {
        super(httpClient, loginService, apiEndpoint);
    }

    testConnection(payload) {
        const headers = this.getBasicHeaders();

        return this.httpClient
            .post(
                `_action/${this.getApiBasePath()}/test-connection`,
                payload,
                { headers },
            )
            .then((response) => ApiService.handleResponse(response));
    }

    testAllConnections() {
        const headers = this.getBasicHeaders();

        return this.httpClient
            .post(
                `_action/${this.getApiBasePath()}/test-connection/all`,
                {},
                { headers },
            )
            .then((response) => ApiService.handleResponse(response));
    }
}

Application.addServiceProvider('PayoneCommercePlatformTestConnectionService', (container) => {
    const initContainer = Application.getContainer('init');

    return new TestConnectionService(initContainer.httpClient, container.loginService);
});
