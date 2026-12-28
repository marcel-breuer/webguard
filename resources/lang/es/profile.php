<?php

declare(strict_types=1);

// Only the entries that the application uses. Every other key falls back to English.
return [
    'notification_settings' => [
        'test' => [
            'messages' => [
                'failed' => 'No se ha podido enviar la notificación de prueba de :channel. Revisa la configuración guardada del canal e inténtalo de nuevo.',
            ],
            'payload' => [
                'title' => 'Notificación de prueba de WebGuard',
                'message' => 'Tu canal de notificación :channel está configurado correctamente.',
            ],
        ],
        'channels' => [
            'slack' => [
                'title' => 'Slack',
                'help' => 'Usa una URL de webhook entrante de Slack.',
            ],
            'telegram' => [
                'title' => 'Telegram',
                'help' => 'Indica tu token de bot y el ID del chat de destino.',
            ],
            'discord' => [
                'title' => 'Discord',
                'help' => 'Usa una URL de webhook de Discord.',
            ],
            'teams' => [
                'title' => 'Microsoft Teams',
                'help' => 'Usa una URL de webhook entrante de Microsoft Teams.',
            ],
            'webhook' => [
                'title' => 'Webhook',
                'help' => 'Envía el contenido de la notificación a un endpoint HTTP propio.',
            ],
            'mobile_push' => [
                'title' => 'Push móvil',
                'help' => 'Envía alertas a los dispositivos iOS y Android registrados.',
            ],
            'email' => [
                'title' => 'Correo electrónico',
                'help' => 'Envía las alertas al correo verificado de tu cuenta.',
                'unverified' => 'Verifica el correo de tu cuenta antes de activar las alertas por correo.',
            ],
        ],
    ],
];
