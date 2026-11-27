<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | First administrator (AdminUserSeeder)
    |--------------------------------------------------------------------------
    |
    | env() is only read here, never in application code. An empty value is
    | treated as "not configured".
    */
    'admin' => [
        'name' => env('ADMIN_NAME', 'Admin'),
        'email' => env('ADMIN_EMAIL'),
        'password' => env('ADMIN_PASSWORD'),
    ],

];
