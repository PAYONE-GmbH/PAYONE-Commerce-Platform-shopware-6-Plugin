import template from './template.html.twig';

const { Component } = Shopware;

Component.override('sw-settings-payment-detail', {
    template,
});
