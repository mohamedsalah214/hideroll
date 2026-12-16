<?php

return [

    /*
    | Who can create an account: "open" (anyone), "invite" (a link from an
    | admin) or "closed". The very first account can always be created, and
    | becomes the admin.
    */
    'registration' => env('HIDEROLL_REGISTRATION', 'invite'),

    /*
    | Storage each new account gets, in gigabytes (encrypted bytes, thumbnails
    | included). Empty means no limit. Admins can change it per account.
    */
    'default_storage_gb' => env('HIDEROLL_STORAGE_GB', 10),

    /*
    | Filesystem disk for encrypted objects: "hideroll" (storage/app/hideroll) or
    | "s3" (S3, Cloudflare R2, Backblaze B2, MinIO… see config/filesystems.php).
    */
    'disk' => env('HIDEROLL_DISK', 'hideroll'),

    /* Largest single photo or video, in megabytes (after encryption). */
    'max_item_mb' => (int) env('HIDEROLL_MAX_ITEM_MB', 2048),

    /* Upload part size in megabytes: the browser sends big files in parts. */
    'part_mb' => 8,

    /* Days an item stays in the trash before it is deleted for good. */
    'trash_days' => (int) env('HIDEROLL_TRASH_DAYS', 30),

    /* Argon2id cost for new passwords (the browser does the work). */
    'kdf' => [
        'ops' => 3,
        'mem' => 64 * 1024 * 1024,
    ],

    /*
    | Map tiles for the Map page. Only tile requests go to this server (the
    | places themselves are decrypted in the browser). Use your own tile
    | server for full privacy.
    */
    'map' => [
        'tiles' => env('HIDEROLL_MAP_TILES', 'https://tile.openstreetmap.org/{z}/{x}/{y}.png'),
        'attribution' => env('HIDEROLL_MAP_ATTRIBUTION', '&copy; OpenStreetMap contributors'),
    ],

    'locales' => [
        'en' => 'English',
        'ar' => 'Arabic',
    ],

];
