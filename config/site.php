<?php

return [
    // Secret-ish admin URL prefix. Change ADMIN_PATH in .env to something hard to guess.
    'admin_path' => env('ADMIN_PATH', 'admin'),

    // Initial admin account used by the database seeder (change the password after first login).
    'admin_email' => env('ADMIN_EMAIL'),
    'admin_password' => env('ADMIN_PASSWORD'),

    'admin_locale' => env('ADMIN_LOCALE', 'en'),

    // Items per page on listing pages.
    'per_page' => 24,
];
