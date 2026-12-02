<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Media disks
    |--------------------------------------------------------------------------
    |
    | `disk` holds originals, `cache_disk` holds generated derivatives. The cache
    | disk is never served directly: MediaDerivativeController streams from it.
    |
    */

    'disk' => 'media',
    'cache_disk' => 'media_cache',

    // Effective cap = min(this, PHP upload_max_filesize / post_max_size).
    'max_kb' => 20480,

    // extension => allowed detected MIME types (never svg/html/js/php/swf/exe/bin/dmg).
    'allowed' => [
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png' => ['image/png'],
        'gif' => ['image/gif'],
        'webp' => ['image/webp'],
        'mp3' => ['audio/mpeg'],
        'ogg' => ['audio/ogg', 'application/ogg'],
        'wav' => ['audio/wav', 'audio/x-wav'],
        'mp4' => ['video/mp4'],
        'webm' => ['video/webm'],
        'pdf' => ['application/pdf'],
        'txt' => ['text/plain'],
        'csv' => ['text/csv', 'text/plain'],
        'zip' => ['application/zip'],
    ],

    'raster_images' => ['image/jpeg', 'image/png', 'image/gif', 'image/webp'],

    // media:sync ignore globs.
    'ignore' => ['.*', 'Thumbs.db', '*.tmp'],

    // Refuse to decode larger images (decompression bombs).
    'max_pixels' => 40_000_000,

    'jpeg_quality' => 82,
    'webp_quality' => 80,

    // IPTC tag => destination.
    'iptc_map' => [
        '2#005' => 'title',
        '2#105' => 'title',
        '2#025' => 'keywords',
        '2#116' => 'copyright',
        '2#080' => 'creator',
        '2#120' => 'description',
        '2#092' => 'location',
        '2#090' => 'city',
        '2#095' => 'province_state',
        '2#101' => 'country',
    ],

];
