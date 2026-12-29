<?php

// Used by "php exora install" for project kinds other than "auth".
// The install/ folder is removed once a kind is chosen.

$accounts = [
    'app/Http/Controllers/Auth',
    'app/Http/Controllers/Account',
    'app/Http/Controllers/DashboardController.php',
    'resources/views/auth',
    'resources/views/account',
    'resources/views/dashboard.exo.php',
    'resources/views/layouts/auth.exo.php',
    'resources/views/layouts/panel.exo.php',
    'routes/auth.php',
    'app/Support/ActivityLog.php',
    'app/Support/DeleteAccount.php',
    'app/Support/SocialAccounts.php',
    'database/migrations/2026_12_23_000008_create_social_accounts_table.php',
    'app/Http/Controllers/Admin',
    'resources/views/admin',
    'routes/admin.php',
    'database/migrations/2026_12_23_000007_add_role_to_users_table.php',
    'database/migrations/2026_12_29_000009_create_role_permissions_table.php',
    'database/migrations/2026_12_29_000010_create_api_tokens_table.php',
    'app/Support/VerificationMail.php',
    'app/Support/EmailChangedMail.php',
    'database/migrations/2026_12_23_000006_create_two_factor_secrets_table.php',
    'tests/Feature/TwoFactorTest.php',
    'tests/Feature/AccountTest.php',
    'database/migrations/2026_12_23_000005_create_email_verification_tokens_table.php',
    'database/migrations/2026_12_23_000004_create_activities_table.php',
    'database/migrations/2026_12_23_000001_create_users_table.php',
    'database/migrations/2026_12_23_000002_create_remember_tokens_table.php',
    'database/migrations/2026_12_23_000003_create_password_reset_tokens_table.php',
    'tests/Feature/AuthTest.php',
    'tests/Feature/EmailVerificationTest.php',
];

return [
    'web' => [
        'replace' => [
            'routes/web.php' => 'install/web/routes.php',
            'resources/views/layouts/app.exo.php' => 'install/web/app.exo.php',
            'database/seeders/DatabaseSeeder.php' => 'install/DatabaseSeeder.php',
        ],
        'delete' => $accounts,
    ],
    'api' => [
        'replace' => [
            'routes/web.php' => 'install/api/routes.php',
            'database/seeders/DatabaseSeeder.php' => 'install/DatabaseSeeder.php',
        ],
        'delete' => [
            ...$accounts,
            'app/Http/Controllers/HomeController.php',
            'app/Http/Controllers/LocaleController.php',
            'resources/views/home.exo.php',
            'resources/views/about.exo.php',
            'resources/views/layouts',
            'resources/views/components',
            'resources/views/errors',
            'public/css',
            'public/js',
            'lang',
        ],
    ],
];
