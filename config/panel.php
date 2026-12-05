<?php

return [
    'token_minutes' => (int) env('PANEL_TOKEN_MINUTES', 120),
    'commerce' => env('PANEL_COMMERCE_ENABLED', true),
    'roles' => [
        'SuperAdmin' => [],
        'Employee' => ['products.view', 'orders.view', 'tickets.view', 'tickets.reply'],
        'Moderator' => ['products.view', 'comments.update', 'comments.delete', 'tickets.view', 'tickets.reply'],
        'Accountant' => ['products.view', 'orders.view', 'invoices.view', 'reports.sales'],
    ],
    'permissions' => [
        'products.view', 'products.create', 'products.update', 'products.delete', 'catalog.manage',
        'shop.manage', 'discounts.manage', 'content.manage', 'comments.update', 'comments.delete',
        'tickets.view', 'tickets.reply', 'orders.view', 'orders.cancel', 'invoices.view',
        'customers.cart', 'customers.favorites', 'reports.sales', 'staff.manage', 'audit.view',
    ],
];
