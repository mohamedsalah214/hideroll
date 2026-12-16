<?php

return [

    'default' => env('FILESYSTEM_DISK', 'local'),

    'disks' => [

        'local' => [
            'driver' => 'local',
            'root' => storage_path('app/private'),
            'serve' => true,
            'throw' => false,
            'report' => false,
        ],

        // Encrypted photos, videos and thumbnails. Nothing here is readable without the users' keys.
        'hideroll' => [
            'driver' => 'local',
            'root' => env('HIDEROLL_STORAGE_PATH', storage_path('app/hideroll')),
            'throw' => true,
            'report' => false,
        ],

        // Any S3-compatible service: AWS, Cloudflare R2, Backblaze B2, Wasabi, MinIO…
        // Set HIDEROLL_DISK=s3 and the AWS_* variables below.
        's3' => [
            'driver' => 's3',
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_DEFAULT_REGION', 'auto'),
            'bucket' => env('AWS_BUCKET'),
            'url' => env('AWS_URL'),
            'endpoint' => env('AWS_ENDPOINT'),
            'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
            'throw' => true,
            'report' => false,
        ],

    ],

];
