import './page/list';
import './page/detail';
import './component/sidebar-filter';

Shopware.Module.register('payone-commerce_platform_log', {
    type: 'plugin',
    name: 'PayoneCommercePlatformLog',
    title: 'payone-commerce-platform.log.list.title',
    description: 'payone-commerce-platform.log.list.description',
    icon: 'regular-file-text',
    color: '#00457C',
    entity: 'payone_commerce_platform_log',

    routes: {
        list: {
            component: 'payone-commerce-platform-log-list',
            path: 'list',
            meta: {
                privilege: 'pcp_log.viewer',
            },
        },
        detail: {
            component: 'payone-commerce-platform-log-detail',
            path: 'detail/:id',
            meta: {
                parentPath: 'payone.commerce_platform_log.list',
                privilege: 'pcp_log.viewer',
            },
        },
    },
});
