<?php

$products = ['products.view', 'products.create', 'products.update', 'products.delete'];
$support = ['faq.manage', 'comments.update', 'comments.delete', 'tickets.view', 'tickets.reply'];
$finance = ['orders.view', 'invoices.view', 'reports.sales', 'payments.view'];
$admin = [
    ...$products, ...$support, ...$finance,
    'catalog.manage', 'shop.manage', 'discounts.manage', 'content.manage', 'ratings.view',
    'orders.cancel', 'customers.view', 'customers.cart', 'customers.favorites', 'staff.manage', 'audit.view',
];

return [
    'demo_admin_email' => env('PANEL_DEMO_ADMIN_EMAIL', 'admin@example.test'),
    'token_minutes' => (int) env('PANEL_TOKEN_MINUTES', 120),
    'commerce' => env('PANEL_COMMERCE_ENABLED', true),
    'roles' => [
        'SuperAdmin' => [],
        'Employee' => $support,
        'Accountant' => $finance,
        'Warehouse' => $products,
        'Admin' => $admin,
    ],
    'permissions' => $admin,
    'staff_roles' => [
        'Employee' => [
            'label' => 'کارمند پشتیبانی',
            'description' => 'ایجاد، ویرایش و حذف پرسش‌های متداول، بررسی و انتشار یا حذف نظرات و مشاهده و پاسخ به تیکت‌ها. به محصولات، سفارش‌ها و امور مالی دسترسی ندارد.',
        ],
        'Accountant' => [
            'label' => 'حسابدار',
            'description' => 'مشاهدهٔ سفارش‌ها، گزارش فروش، سوابق خرید و تخفیف‌ها، پیگیری تراکنش‌ها و مغایرت‌ها و چاپ فاکتور. امکان لغو سفارش، تغییر وضعیت پرداخت یا جابه‌جایی وجه ندارد.',
        ],
        'Warehouse' => [
            'label' => 'انباردار',
            'description' => 'مشاهده، ایجاد، ویرایش و حذف محصولات، افزودن ویژگی در فرم محصول، مدیریت تنوع‌ها و موجودی و افزایش گروهی قیمت. به مدیریت مستقل ویژگی‌ها، تخفیف همگانی و امور مالی دسترسی ندارد.',
        ],
        'Admin' => [
            'label' => 'ادمین',
            'description' => 'مدیریت روزمرهٔ فروشگاه، کالاها، محتوا، مشتریان، پشتیبانی، سفارش‌ها و کارکنان غیرمدیر و مشاهدهٔ گزارش‌های مالی. نمی‌تواند نقش خود یا مدیران را تغییر دهد، مدیر بسازد یا وجه جابه‌جا کند.',
        ],
    ],
];
