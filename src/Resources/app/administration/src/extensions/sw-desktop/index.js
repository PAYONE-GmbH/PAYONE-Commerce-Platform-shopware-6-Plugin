/**
 * Announces a newer plugin version once per user and version, right after the administration has loaded.
 */
Shopware.Component.override('sw-desktop', {
    methods: {
        createdComponent() {
            this.$super('createdComponent');
            this.pcpAnnounceUpdate();
        },

        pcpAnnounceUpdate() {
            if (!Shopware.Service('acl').can('system.plugin_maintain')) {
                return;
            }
            const updateCheck = Shopware.Service('PayoneCommercePlatformUpdateCheckService');

            updateCheck.getStatus().then((status) => {
                if (!status?.latestVersion || status.notified) {
                    return;
                }

                Shopware.Store.get('notification').createNotification({
                    variant: 'info',
                    autoClose: false,
                    title: this.$t('payone-commerce-platform.update-check.title'),
                    message: this.$t('payone-commerce-platform.update-check.available', {
                        latestVersion: status.latestVersion,
                        installedVersion: status.installedVersion,
                    }),
                    // Same check as the dashboard card: the core opens any parsable URL, javascript: included.
                    actions: status.releaseUrl?.startsWith('https://github.com/')
                        ? [
                            {
                                label: this.$t('payone-commerce-platform.update-check.openRelease'),
                                route: status.releaseUrl,
                            },
                        ]
                        : [],
                });
                updateCheck.markNotified(status.latestVersion);
            });
        },
    },
});
