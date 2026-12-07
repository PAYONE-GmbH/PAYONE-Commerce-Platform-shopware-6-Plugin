const { Application } = Shopware;
const ApiService      = Shopware.Classes.ApiService;

/**
 * The plugin settings without the API secrets. Unlike the system config API, it does not need the right to
 * read the whole system config.
 */
class PluginConfigService extends ApiService {
    constructor(httpClient, loginService, apiEndpoint = 'payone-commerce-platform') {
        super(httpClient, loginService, apiEndpoint);
    }

    getValues(salesChannelId) {
        const headers = this.getBasicHeaders();

        return this.httpClient
            .get(
                `_action/${this.getApiBasePath()}/config`,
                {
                    headers,
                    params: salesChannelId ? { salesChannelId } : {},
                },
            )
            .then((response) => ApiService.handleResponse(response));
    }
}

Application.addServiceProvider('PayoneCommercePlatformPluginConfigService', (container) => {
    const initContainer = Application.getContainer('init');

    return new PluginConfigService(initContainer.httpClient, container.loginService);
});
