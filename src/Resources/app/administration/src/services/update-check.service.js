const { Application } = Shopware;
const ApiService      = Shopware.Classes.ApiService;

/**
 * Whether a newer plugin version is available. The growl message and the dashboard card both need the status,
 * so it is requested only once per page load.
 */
class UpdateCheckService extends ApiService {
    constructor(httpClient, loginService, apiEndpoint = 'payone-commerce-platform') {
        super(httpClient, loginService, apiEndpoint);
        this.statusRequest = null;
    }

    getStatus() {
        if (this.statusRequest === null) {
            this.statusRequest = this.httpClient
                .get(`_action/${this.getApiBasePath()}/update-check`, { headers: this.getBasicHeaders() })
                .then((response) => ApiService.handleResponse(response))
                .catch(() => null);
        }

        return this.statusRequest;
    }

    markNotified(version) {
        return this.httpClient
            .post(
                `_action/${this.getApiBasePath()}/update-check/notified`,
                { version },
                { headers: this.getBasicHeaders() },
            )
            .catch(() => null);
    }

    /** The changelog in the language of the administration, English if there is none in it. */
    static changelogFor(status, locale) {
        const changelog = status?.changelog ?? {};

        return changelog[locale] ?? changelog['en-GB'] ?? [];
    }
}

export default UpdateCheckService;

Application.addServiceProvider('PayoneCommercePlatformUpdateCheckService', (container) => {
    const initContainer = Application.getContainer('init');

    return new UpdateCheckService(initContainer.httpClient, container.loginService);
});
