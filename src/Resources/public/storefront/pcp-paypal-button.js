/**
 * PayPal JavaScript SDK flow of the PAYONE plugin (plain script, no build step).
 *
 * Checkout confirm page ([data-pcp-paypal-checkout]): the PayPal button replaces the order submit button. Its
 * createOrder places the Shopware order by submitting the confirm form, then fetches the PayPal order PAYONE created
 * for it. After the customer's approval the shop confirms it at PAYONE (complete-order) and continues to
 * Shopware's finalize URL.
 *
 * Approval page ([data-pcp-paypal]): fallback for an order that exists already, e.g. after the customer closed
 * the PayPal window. Same button, for the known PayPal order.
 */
(function () {
    'use strict';

    var APPROVAL_PATH = /\/pcp\/paypal\/[a-f0-9]{32}$/;

    function readOptions(element) {
        try {
            return JSON.parse(element.getAttribute('data-pcp-paypal-options') || '{}');
        } catch (e) {
            return {};
        }
    }

    function loadSdk(url) {
        if (window.paypal && window.paypal.Buttons) {
            return Promise.resolve();
        }

        return new Promise(function (resolve, reject) {
            var script = document.createElement('script');
            var timer  = window.setTimeout(function () {
                reject(new Error('PayPal SDK timed out'));
            }, 30000);
            script.src     = url;
            script.onload  = function () {
                window.clearTimeout(timer);
                resolve();
            };
            script.onerror = function () {
                window.clearTimeout(timer);
                reject(new Error('PayPal SDK failed'));
            };
            document.head.appendChild(script);
        });
    }

    function json(response) {
        return response.json().then(function (body) {
            if (!response.ok) {
                throw new Error('Request failed');
            }

            return body;
        });
    }

    /** Confirms the approval at PAYONE through the shop, then continues to Shopware's finalize URL. */
    function confirmApproval(completeUrl, orderId) {
        return fetch(completeUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            body: JSON.stringify({ orderId: orderId })
        }).then(json).then(function (body) {
            if (!body.redirect) {
                throw new Error('Missing redirect');
            }
            window.location.assign(body.redirect);
        });
    }

    function show(message, text, type) {
        message.textContent = text;
        message.className   = 'alert alert-' + (type || 'danger');
        message.hidden      = false;
    }

    function initCheckout(root) {
        var options  = readOptions(root);
        var form     = document.getElementById('confirmOrderForm');
        var submit   = form && (form.querySelector('[type="submit"]')
            || document.querySelector('[type="submit"][form="' + form.id + '"]'));
        var message  = root.querySelector('[data-pcp-paypal-message]');
        var payment  = null; // { orderId, completeUrl, approveUrl } of the placed order

        if (!form || !submit || !options.sdkUrl) {
            return;
        }

        loadSdk(options.sdkUrl).then(function () {
            var buttons = window.paypal.Buttons({
                onClick: function (data, actions) {
                    // Terms checkbox and the other required fields of the confirm form.
                    return form.reportValidity() ? actions.resolve() : actions.reject();
                },
                createOrder: function () {
                    if (payment) {
                        return payment.orderId;
                    }

                    // Places the order like the submit button would; Shopware redirects to the approval page.
                    return fetch(form.action, {
                        method: 'POST',
                        credentials: 'same-origin',
                        body: new FormData(form)
                    }).then(function (response) {
                        var url = response.url.split('?')[0];

                        if (!APPROVAL_PATH.test(new URL(url).pathname)) {
                            // Not the SDK flow (e.g. an error page): show what Shopware answered.
                            window.location.assign(response.url);
                            throw new Error('No PayPal order');
                        }

                        return fetch(url + '/order', {
                            credentials: 'same-origin',
                            headers: { 'X-Requested-With': 'XMLHttpRequest' }
                        }).then(json);
                    }).then(function (body) {
                        if (!body.orderId) {
                            window.location.assign(body.redirect);
                            throw new Error('No PayPal order');
                        }
                        payment = body;

                        return body.orderId;
                    }).catch(function (error) {
                        if (!payment && error.message !== 'No PayPal order') {
                            // The order may exist already; the customer finds it in the account.
                            window.location.assign(root.getAttribute('data-pcp-paypal-fallback-url'));
                        }
                        throw error;
                    });
                },
                onApprove: function () {
                    root.hidden = true;

                    return confirmApproval(payment.completeUrl, payment.orderId).catch(function () {
                        window.location.assign(payment.approveUrl);
                    });
                },
                onCancel: function () {
                    // The order is placed already; it can still be paid on its approval page.
                    if (payment) {
                        window.location.assign(payment.approveUrl);
                    }
                },
                onError: function () {
                    if (payment) {
                        window.location.assign(payment.approveUrl);

                        return;
                    }
                    show(message, root.getAttribute('data-pcp-paypal-error'));
                }
            });

            if (!buttons.isEligible || buttons.isEligible()) {
                return buttons.render(root.querySelector('[data-pcp-paypal-buttons]')).then(function () {
                    // Only now replace the submit button, so a failed SDK leaves the normal checkout usable.
                    submit.hidden = true;
                });
            }
        }).catch(function () {
            // The submit button stays; the order then continues on the approval page.
        });
    }

    function initApproval(root) {
        var options = readOptions(root);
        var message = root.querySelector('[data-pcp-paypal-message]');
        var buttons = root.querySelector('[data-pcp-paypal-buttons]');
        var retry   = root.querySelector('[data-pcp-paypal-retry]');
        var busy    = false;

        function complete() {
            if (busy) {
                return;
            }
            busy         = true;
            retry.hidden = true;
            show(message, root.getAttribute('data-pcp-paypal-processing'), 'info');
            confirmApproval(options.completeUrl, options.orderId).catch(function () {
                busy         = false;
                retry.hidden = false;
                show(message, root.getAttribute('data-pcp-paypal-error'));
            });
        }

        retry.addEventListener('click', complete);

        loadSdk(options.sdkUrl).then(function () {
            return window.paypal.Buttons({
                createOrder: function () {
                    // PAYONE already created the PayPal order for this payment.
                    return options.orderId;
                },
                onApprove: function () {
                    buttons.hidden = true;
                    complete();
                },
                onCancel: function () {
                    show(message, root.getAttribute('data-pcp-paypal-cancelled'), 'warning');
                },
                onError: function () {
                    show(message, root.getAttribute('data-pcp-paypal-error'));
                }
            }).render(buttons);
        }).catch(function () {
            show(message, root.getAttribute('data-pcp-paypal-error'));
        });
    }

    document.querySelectorAll('[data-pcp-paypal-checkout]').forEach(initCheckout);
    document.querySelectorAll('[data-pcp-paypal]').forEach(initApproval);
}());
