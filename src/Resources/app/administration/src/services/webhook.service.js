const { Application } = Shopware;
const ApiService      = Shopware.Classes.ApiService;

/**
 * The webhook URL to register at PAYONE and the webhook events the shop received recently.
 */
class WebhookService extends ApiService {
    constructor(httpClient, loginService, apiEndpoint = 'payone-commerce-platform') {
        super(httpClient, loginService, apiEndpoint);
    }

    getOverview({ page = 1, limit = 25, environment = null, profileId = null } = {}) {
        const params = { page, limit };

        if (profileId) {
            params.profileId = profileId;
        }

        if (environment) {
            params.environment = environment;
        }

        return this.httpClient
            .get(`_action/${this.getApiBasePath()}/webhooks`, { params, headers: this.getBasicHeaders() })
            .then((response) => ApiService.handleResponse(response));
    }
}

export default WebhookService;

Application.addServiceProvider('PayoneCommercePlatformWebhookService', (container) => {
    const initContainer = Application.getContainer('init');

    return new WebhookService(initContainer.httpClient, container.loginService);
});
