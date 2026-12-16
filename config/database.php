<?php

// The web server, queue worker and scheduler all write to the same database.
// On SQLite, WAL mode and a busy timeout keep them from locking each other out.
// Other connections (mysql, pgsql...) keep the framework defaults.

return [

    'connections' => [

        'sqlite' => [
            'driver' => 'sqlite',
            'url' => env('DB_URL'),
            'database' => env('DB_DATABASE', database_path('database.sqlite')),
            'prefix' => '',
            'foreign_key_constraints' => env('DB_FOREIGN_KEYS', true),
            'busy_timeout' => 5000,
            'journal_mode' => 'wal',
            'synchronous' => 'normal',
        ],

    ],

];
