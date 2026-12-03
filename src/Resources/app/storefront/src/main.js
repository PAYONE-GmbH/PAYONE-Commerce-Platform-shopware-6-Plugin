import PcpPaymentPlugin from './pcp-payment.plugin';
import PcpStatusPlugin from './pcp-status.plugin';

// Disable generic form persistence before Shopware initializes its form plugins.
// Both hidden tokens and visible bank details belong to the current submission only.
document.querySelectorAll('[data-pcp-payment]').forEach((element) => {
    const form = document.getElementById(element.dataset.pcpForm || 'confirmOrderForm');
    form?.removeAttribute('data-form-preserver');
    form?.removeAttribute('data-form-preserver-options');
});

window.PluginManager.register('PcpPayment', PcpPaymentPlugin, '[data-pcp-payment]');
window.PluginManager.register('PcpStatus', PcpStatusPlugin, '[data-pcp-status]');
