<?php

declare(strict_types=1);

// Only the entries that the application uses. Every other key falls back to English.
return [
    'read' => 'Leída',
    'status' => [
        'success' => 'Correcto',
        'redirect' => 'Redirección',
        'client_error' => 'Error del cliente',
        'server_error' => 'Error del servidor',
        'unknown' => 'Desconocido',
        'maintenance' => 'Mantenimiento',
    ],
    'status_change' => [
        'up' => 'Último cambio de estado: monitor recuperado.',
        'down' => 'Último cambio de estado: monitor caído.',
        'unknown' => 'Último cambio de estado: estado desconocido.',
        'maintenance' => 'Último cambio de estado: monitor en mantenimiento.',
    ],
    'status_messages' => [
        'up' => 'El estado del monitor :name ha cambiado a UP',
        'down' => 'El estado del monitor :name ha cambiado a DOWN',
    ],
    'alert_messages' => [
        'status_down' => ':name (:target) está ahora CAÍDO.',
        'status_up' => ':name (:target) vuelve a estar ACTIVO.',
        'performance_degraded' => 'El rendimiento de :name (:target) ha empeorado.',
        'performance_recovered' => 'El rendimiento de :name (:target) se ha recuperado.',
        'flapping' => ':name cambia de estado repetidamente. Las notificaciones se agrupan hasta que el estado se mantenga estable.',
        'escalation' => ':name sigue caído; paso de escalado :step.',
        'ssl_subject' => 'Certificado SSL',
        'domain_subject' => 'Registro del dominio',
        'expiry_unknown' => ':subject de :name (:target): fecha de vencimiento desconocida.',
        'expired' => ':subject de :name (:target): venció el :expires_at.',
        'expiring' => ':subject de :name (:target): vence en :days días, el :expires_at.',
    ],
    'regional_consensus' => [
        'message' => 'Incidente (:classification): han fallado :failed_count de las :reporting ubicaciones que informaron. Se requerían :required fallos de :total ubicaciones seleccionadas. Con fallo: :failed_locations. Sin resultados: :unavailable_locations.',
        'none' => 'ninguna',
        'statuses' => [
            'regional' => 'Caída regional',
            'global' => 'Caída global',
        ],
        'availability' => [
            'stale' => 'obsoleto',
            'missing' => 'sin datos',
        ],
    ],
    'ssl_messages' => [
        'expiring' => 'El certificado SSL de :name caduca pronto.',
        'expired' => 'El certificado SSL de :name ha caducado.',
    ],
    'domain_messages' => [
        'expiring' => 'El dominio :name vence pronto.',
        'expired' => 'El dominio :name ha vencido.',
    ],
    'performance_messages' => [
        'degraded' => 'El tiempo de respuesta de :name en :location es de :current_ms ms, un :increase_percent % por encima de su mediana histórica de :baseline_ms ms.',
        'recovered' => 'El tiempo de respuesta de :name en :location se ha recuperado a :current_ms ms frente a su mediana histórica de :baseline_ms ms.',
    ],
];
