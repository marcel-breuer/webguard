<?php

declare(strict_types=1);

// Only the entries that the application uses. Every other key falls back to English.
return [
    'server_instances' => [
        'fields' => [
            'none' => 'Ninguno',
        ],
        'health' => [
            'healthy' => 'Accesible',
            'stale' => 'Inaccesible',
            'never_seen' => 'Sin informes',
            'inactive' => 'Inactiva',
        ],
    ],
];
