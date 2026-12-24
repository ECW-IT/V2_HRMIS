<?php

return [
    'name' => 'Payroll',
    // PLACEHOLDER — confirm with Finance
    'advance_limit_percent' => 50,

    'cashier' => [
        'base_url' => env('CASHIER_API_BASE_URL', 'http://erpapi.ecw.lk/api/v1'),
        'timeout' => (int) env('CASHIER_API_TIMEOUT', 30),
        'integration_system' => env('CASHIER_INTEGRATION_SYSTEM', 'payroll'),
        /**
         * Map local company_id => ERP cashier branch_id.
         * Override in a local config or via Config::set in tests.
         *
         * @var array<int|string, int>
         */
        'branch_by_company' => [
            1 => 1, // CO1 Nittambuwa => ERP cashier branch 1
        ],
    ],
];
