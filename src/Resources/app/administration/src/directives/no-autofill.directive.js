// Chrome fills a saved admin login into any text field followed by a password field, e.g. API key and secret,
// and saving the form then stores it. The meteor fields do not pass autocomplete on to their input.
Shopware.Directive.register('pcp-no-autofill', {
    mounted(el) {
        el.querySelectorAll('input').forEach((input) => {
            input.setAttribute('autocomplete', 'password' === input.type ? 'new-password' : 'off');
        });
    },
});
