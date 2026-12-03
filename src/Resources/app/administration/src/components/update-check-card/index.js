import template from './template.html.twig';
import './style.scss';
import UpdateCheckService from '../../services/update-check.service';

/**
 * Dashboard notice for a newer plugin version. The changelog of every version since the installed one and the
 * update instructions are folded away to keep the dashboard compact.
 *
 * The changelog is rendered as text only (no v-html): it comes from an external repository.
 */
Shopware.Component.register('payone-commerce-platform-update-check-card', {
    template,

    data() {
        return {
            status: null,
            expanded: false,
        };
    },

    computed: {
        locale() {
            return Shopware.Store.get('session').currentLocale ?? 'en-GB';
        },

        /** Each version's lines, with consecutive items grouped into one list. */
        versions() {
            return UpdateCheckService.changelogFor(this.status, this.locale).map((entry) => ({
                version: entry.version,
                blocks: entry.lines.reduce((blocks, line) => {
                    const last = blocks[blocks.length - 1];

                    if (line.type === 'item') {
                        if (last?.type === 'list') {
                            last.items.push(line.text);
                        } else {
                            blocks.push({ type: 'list', items: [line.text] });
                        }
                    } else {
                        blocks.push({ type: line.type, text: line.text });
                    }

                    return blocks;
                }, []),
            }));
        },

        releaseUrl() {
            const url = this.status?.releaseUrl ?? '';

            return url.startsWith('https://github.com/') ? url : null;
        },
    },

    methods: {
        openRelease() {
            window.open(this.releaseUrl, '_blank', 'noopener,noreferrer');
        },
    },

    created() {
        if (!Shopware.Service('acl').can('system.plugin_maintain')) {
            return;
        }

        Shopware.Service('PayoneCommercePlatformUpdateCheckService').getStatus().then((status) => {
            this.status = status?.latestVersion ? status : null;
        });
    },
});
