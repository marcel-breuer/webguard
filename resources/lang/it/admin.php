<?php

declare(strict_types=1);

// Only the entries that the application uses. Every other key falls back to English.
return [
    'server_instances' => [
        'fields' => [
            'none' => 'Nessuno',
        ],
        'health' => [
            'healthy' => 'Raggiungibile',
            'stale' => 'Non raggiungibile',
            'never_seen' => 'Nessun report',
            'inactive' => 'Inattiva',
        ],
    ],
];
