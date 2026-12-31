<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Ignored Queries Patterns
    |--------------------------------------------------------------------------
    |
    | Define patterns for SQL queries and routes that LaraDumps should ignore.
    | Useful for preventing logs of repetitive or unnecessary queries/routes.
    |
    */
    'queries' => [
        'ignore_sql_patterns' => [
            '', // select * from `*` where `id` = 1
        ],
        'ignore_routes_patterns' => [
            'horizon/*',
            'telescope/*',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Environment
    |--------------------------------------------------------------------------
    |
    | Read here so `php artisan config:cache` keeps them: a cached config stops
    | Laravel from loading .env, and LaraDumps reads these as env vars.
    |
    */
    'env' => [
        'LARADUMPS_DISPATCHER' => env('LARADUMPS_DISPATCHER'),
        'LARADUMPS_PROJECT_PATH' => env('LARADUMPS_PROJECT_PATH'),
        'LARADUMPS_WORKTREE' => env('LARADUMPS_WORKTREE'),
        'LARADUMPS_LENS' => env('LARADUMPS_LENS'),
    ],
];
