<?php

declare(strict_types=1);

// Project specific PHPUnuhi adjustments, converted from the former configs in dev-ops/phpunuhi.
// Only data, the base config in the QA image decides what is allowed.

return [
    'sets' => [
        'Administration' => [
            'styles' => [['name' => 'snake']],
            'caseStyleIgnore' => [
                ['key' => 'paypal-v2-extra-config', 'fqp' => false],
                'pcpAdmin.paymentMethods.pcp_paypal_v2',
            ],
        ],
        'Storefront' => [
            'caseStyleIgnore' => [
                'error.CHECKOUT__VALIDATE_PREPARED_PAYMENT_ERROR',
                'error.CHECKOUT__ASYNC_PAYMENT_PROCESS_INTERRUPTED',
            ],
        ],
    ],
];
