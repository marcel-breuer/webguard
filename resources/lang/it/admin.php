<?php

declare(strict_types=1);

// Only the entries that public emails need. Every other key falls back to English.
return [
    'server_instances' => [
        'health' => [
            'healthy' => 'Raggiungibile',
            'stale' => 'Non raggiungibile',
            'never_seen' => 'Nessun report',
            'inactive' => 'Inattiva',
        ],
    ],
];
