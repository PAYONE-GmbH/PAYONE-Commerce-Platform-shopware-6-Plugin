export const CONFIG_DOMAIN = 'PayoneCommercePlatform.config';

const ALL_SALES_CHANNELS_KEY = '__all__';

export function cacheKey(salesChannelId) {
    return salesChannelId ?? ALL_SALES_CHANNELS_KEY;
}

export default {
    state: () => ({
        values: {},
    }),

    actions: {
        // Sales-channel overrides fall back to the "all sales channels" values wherever they're not
        // set (Shopware core's own SystemConfigService::getDomain() merge behaviour) — that's why this
        // never needs to know in advance whether a channel-specific override actually exists.
        loadConfig(salesChannelId) {
            const key = cacheKey(salesChannelId);

            if (this.values[key]) {
                return Promise.resolve(this.values[key]);
            }

            // Not the system config API: that one needs the right to read all system config and returns the secrets.
            return Shopware.Service('PayoneCommercePlatformPluginConfigService')
                .getValues(salesChannelId)
                .then((values) => {
                    this.values[key] = values;

                    return values;
                });
        },
    },
};
