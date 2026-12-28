<?php

declare(strict_types=1);

// Only the entries that the application uses. Every other key falls back to English.
return [
    'server_instances' => [
        'fields' => [
            'none' => 'Aucun',
        ],
        'health' => [
            'healthy' => 'Joignable',
            'stale' => 'Injoignable',
            'never_seen' => 'Aucun rapport',
            'inactive' => 'Inactive',
        ],
    ],
];
