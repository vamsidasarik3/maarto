<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Git Branching Strategy
    |--------------------------------------------------------------------------
    */
    'git' => [
        'remote' => env('DEPLOY_GIT_REMOTE', 'origin'),
        'production_branch' => env('DEPLOY_PRODUCTION_BRANCH', 'main'),
        'develop_branch' => env('DEPLOY_DEVELOP_BRANCH', 'develop'),
        'release_prefix' => 'release/',
        'tag_prefix' => 'v-',
    ],

    /*
    |--------------------------------------------------------------------------
    | Environments
    |--------------------------------------------------------------------------
    */
    'environments' => [
        'staging' => [
            'path' => env('DEPLOY_STAGING_PATH', '/var/www/maarto-staging'),
            'url' => env('DEPLOY_STAGING_URL', 'https://staging.maarto.example'),
            'host' => env('DEPLOY_STAGING_HOST', ''),
            'user' => env('DEPLOY_STAGING_USER', 'deploy'),
            'port' => (int) env('DEPLOY_STAGING_PORT', 22),
        ],
        'production' => [
            'path' => env('DEPLOY_PRODUCTION_PATH', '/var/www/maarto'),
            'url' => env('DEPLOY_PRODUCTION_URL', 'http://abhi.vkrishna.in:8084'),
            'host' => env('DEPLOY_PRODUCTION_HOST', ''),
            'user' => env('DEPLOY_PRODUCTION_USER', 'deploy'),
            'port' => (int) env('DEPLOY_PRODUCTION_PORT', 22),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Retention Policy
    |--------------------------------------------------------------------------
    */
    'retention' => [
        'keep_releases' => (int) env('DEPLOY_KEEP_RELEASES', 5),
        'keep_backups' => (int) env('DEPLOY_KEEP_BACKUPS', 10),
    ],

    /*
    |--------------------------------------------------------------------------
    | Deployment Modules Registry
    |--------------------------------------------------------------------------
    |
    | Each module maps to an isolated Git feature branch, its approved
    | migration files (relative to project root), dependencies, and
    | verification test commands.
    |
    */
    'modules' => [
        'authentication' => [
            'name' => 'Authentication (Admin & Customer)',
            'description' => 'Separate admin_users and users guards, login, registration, email verification, password resets, and Google OAuth.',
            'branch' => 'feature/authentication',
            'dependencies' => [],
            'migrations' => [
                'database/migrations/0001_01_01_000000_create_users_table.php',
                'database/migrations/0001_01_01_000001_create_cache_table.php',
                'database/migrations/0001_01_01_000002_create_jobs_table.php',
                'database/migrations/2026_01_01_000001_create_admin_users_table.php',
                'database/migrations/2026_01_01_000002_add_profile_fields_to_users_table.php',
                'database/migrations/2026_12_12_000001_add_customer_auth_fields_to_users_table.php',
                'database/migrations/2026_12_12_000002_allow_suspended_status_on_users_table.php',
            ],
            'required_services' => ['mysql', 'php', 'web'],
            'test_commands' => [
                'php artisan test tests/Feature/AdminAuthTest.php tests/Feature/CustomerAuthTest.php',
            ],
            'status' => 'implemented',
            'enabled' => true,
        ],

        'user-management' => [
            'name' => 'User, Role & Customer Management',
            'description' => 'Admin users CRUD, Spatie RBAC roles & permissions, customer management, settings, and activity logs.',
            'branch' => 'feature/user-management',
            'dependencies' => ['authentication'],
            'migrations' => [
                'database/migrations/2026_01_01_000003_create_settings_table.php',
                'database/migrations/2026_12_12_120623_create_permission_tables.php',
                'database/migrations/2026_12_12_120624_create_activity_log_table.php',
            ],
            'required_services' => ['mysql', 'php', 'web'],
            'test_commands' => [
                'php artisan test tests/Feature/AdminUserManagementTest.php tests/Feature/AdminCustomerManagementTest.php tests/Feature/AdminRbacTest.php tests/Feature/AdminSystemModulesTest.php',
            ],
            'status' => 'implemented',
            'enabled' => true,
        ],

        'notifications' => [
            'name' => 'System Notifications',
            'description' => 'Database notification table and notification infrastructure.',
            'branch' => 'feature/notifications',
            'dependencies' => ['authentication'],
            'migrations' => [
                'database/migrations/2026_01_01_000004_create_notifications_table.php',
            ],
            'required_services' => ['mysql', 'php'],
            'test_commands' => [
                'php artisan test --filter=AdminSystemModulesTest',
            ],
            'status' => 'implemented',
            'enabled' => true,
        ],

        'payment' => [
            'name' => 'Payment Gateway',
            'description' => 'Payment gateway integration, webhooks, and transaction ledger.',
            'branch' => 'feature/payment',
            'dependencies' => ['authentication'],
            'migrations' => [],
            'required_services' => ['mysql', 'php', 'web'],
            'test_commands' => [],
            'status' => 'planned',
            'enabled' => false,
        ],

        'products' => [
            'name' => 'Products Catalog',
            'description' => 'Product catalog, categories, and inventory management.',
            'branch' => 'feature/products',
            'dependencies' => ['authentication', 'user-management'],
            'migrations' => [],
            'required_services' => ['mysql', 'php', 'web'],
            'test_commands' => [],
            'status' => 'planned',
            'enabled' => false,
        ],

        'services' => [
            'name' => 'Service Marketplace',
            'description' => 'Service listings, provider profiles, and service categories.',
            'branch' => 'feature/services',
            'dependencies' => ['authentication', 'user-management'],
            'migrations' => [],
            'required_services' => ['mysql', 'php', 'web'],
            'test_commands' => [],
            'status' => 'planned',
            'enabled' => false,
        ],

        'orders' => [
            'name' => 'Order Management',
            'description' => 'Order lifecycle, fulfillment, and invoices.',
            'branch' => 'feature/orders',
            'dependencies' => ['authentication', 'payment', 'products'],
            'migrations' => [],
            'required_services' => ['mysql', 'php', 'web', 'queue'],
            'test_commands' => [],
            'status' => 'planned',
            'enabled' => false,
        ],

        'bookings' => [
            'name' => 'Service Bookings',
            'description' => 'Customer service booking scheduling and status tracking.',
            'branch' => 'feature/bookings',
            'dependencies' => ['authentication', 'services', 'payment'],
            'migrations' => [],
            'required_services' => ['mysql', 'php', 'web', 'queue'],
            'test_commands' => [],
            'status' => 'planned',
            'enabled' => false,
        ],

        'referrals' => [
            'name' => 'Referral Program',
            'description' => 'Customer referral codes, tracking, and reward rules.',
            'branch' => 'feature/referrals',
            'dependencies' => ['authentication'],
            'migrations' => [],
            'required_services' => ['mysql', 'php'],
            'test_commands' => [],
            'status' => 'planned',
            'enabled' => false,
        ],

        'wallet' => [
            'name' => 'Customer Wallet',
            'description' => 'Wallet balance, credits, debits, and payouts.',
            'branch' => 'feature/wallet',
            'dependencies' => ['authentication', 'payment'],
            'migrations' => [],
            'required_services' => ['mysql', 'php'],
            'test_commands' => [],
            'status' => 'planned',
            'enabled' => false,
        ],
    ],

];
