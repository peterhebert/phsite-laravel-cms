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
    'reserved_slugs' => ['admin', 'search', 'feed', 'media', 'tag', 'storage', 'build', 'up', 'livewire', 'login'],

    /*
    |--------------------------------------------------------------------------
    | Content tree & navigation (spec 04 section 2.2)
    |--------------------------------------------------------------------------
    |
    | max_depth caps the parent chain, recent_limit sizes the "recent" lists and
    | nav_depth is the deepest menu level rendered. nav_cache_ttl is in seconds.
    */
    'content' => ['max_depth' => 8, 'recent_limit' => 5, 'nav_depth' => 2],
    'nav_cache_ttl' => 3600,

    /*
    |--------------------------------------------------------------------------
    | Reserved custom-field handles (spec 03 section 2.3)
    |--------------------------------------------------------------------------
    |
    | New field handles may not use these names. Existing fields are unaffected.
    */
    'reserved_field_handles' => [
        'id', 'title', 'subtitle', 'slug', 'path', 'author', 'locale', 'status', 'parent', 'parent_id',
        'type', 'fields', 'content_blocks', 'meta_description', 'published_at', 'expires_at',
        'created_at', 'updated_at', 'date_created', 'date_updated', 'children', 'tags', 'media',
        'dir_listing', 'subdirs', 'name', 'email', 'password', 'role',
    ],

    /*
    |--------------------------------------------------------------------------
    | Component blocks (spec 03 section 4)
    |--------------------------------------------------------------------------
    */
    'blocks' => ['max_per_page' => 50, 'listing_max_items' => 24],

    /*
    |--------------------------------------------------------------------------
    | Hosts allowed to render as an <iframe> in media_embed blocks
    |--------------------------------------------------------------------------
    */
    'embed_hosts' => ['www.youtube.com', 'youtube.com', 'youtu.be', 'player.vimeo.com', 'vimeo.com'],

];
