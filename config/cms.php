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

    /*
    |--------------------------------------------------------------------------
    | Reserved first URL segments
    |--------------------------------------------------------------------------
    |
    | Language codes may not collide with these (spec 00 section 3.3).
    */
    'reserved_slugs' => ['admin', 'search', 'feed', 'media', 'tag', 'storage', 'build', 'up'],

];
