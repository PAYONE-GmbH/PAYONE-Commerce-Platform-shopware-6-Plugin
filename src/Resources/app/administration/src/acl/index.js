// Not destructured: the methods of the service use `this`.
const privileges = Shopware.Service('privileges');

// Payment profiles: credentials and settings of the PAYONE payment methods (Settings > Plugins).
privileges.addPrivilegeMappingEntry({
    category: 'permissions',
    parent: 'settings',
    key: 'pcp_payment_profile',
    roles: {
        viewer: {
            privileges: [
                'payone_commerce_platform_payment_profile:read',
                'payment_method:read',
                'sales_channel:read',
                'state_machine:read',
                'state_machine_state:read',
                'state_machine_transition:read',
            ],
            dependencies: [],
        },
        editor: {
            // Covers the Apple Pay certificate upload and the connection test, both of which the API
            // guards with payone_commerce_platform_payment_profile:update.
            privileges: [
                'payone_commerce_platform_payment_profile:update',
            ],
            dependencies: [
                'pcp_payment_profile.viewer',
            ],
        },
        creator: {
            privileges: [
                'payone_commerce_platform_payment_profile:create',
            ],
            dependencies: [
                'pcp_payment_profile.viewer',
                'pcp_payment_profile.editor',
            ],
        },
        deleter: {
            privileges: [
                'payone_commerce_platform_payment_profile:delete',
            ],
            dependencies: [
                'pcp_payment_profile.viewer',
                'pcp_payment_profile.editor',
            ],
        },
    },
});

// Log: contains remains of orders (references, amounts, API exchanges), so reading it also requires the
// right to read orders and customers.
privileges.addPrivilegeMappingEntry({
    category: 'permissions',
    parent: 'settings',
    key: 'pcp_log',
    roles: {
        viewer: {
            privileges: [
                'payone_commerce_platform_log:read',
                'payment_method:read',
                privileges.getPrivileges('order.viewer'),
                privileges.getPrivileges('customer.viewer'),
            ],
            dependencies: [
                'order.viewer',
                'customer.viewer',
            ],
        },
    },
});
