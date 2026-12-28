<?php

declare(strict_types=1);

// Only the entries that the application uses. Every other key falls back to English.
return [
    'notification_settings' => [
        'test' => [
            'messages' => [
                'failed' => 'La notification de test :channel n’a pas pu être envoyée. Vérifiez la configuration enregistrée du canal et réessayez.',
            ],
            'payload' => [
                'title' => 'Notification de test WebGuard',
                'message' => 'Votre canal de notification :channel est correctement configuré.',
            ],
        ],
        'channels' => [
            'slack' => [
                'title' => 'Slack',
                'help' => 'Utilisez une URL de webhook entrant Slack.',
            ],
            'telegram' => [
                'title' => 'Telegram',
                'help' => 'Indiquez votre jeton de bot et l’ID du chat cible.',
            ],
            'discord' => [
                'title' => 'Discord',
                'help' => 'Utilisez une URL de webhook Discord.',
            ],
            'teams' => [
                'title' => 'Microsoft Teams',
                'help' => 'Utilisez une URL de webhook entrant Microsoft Teams.',
            ],
            'webhook' => [
                'title' => 'Webhook',
                'help' => 'Envoyez le contenu de la notification à un point de terminaison HTTP de votre choix.',
            ],
            'mobile_push' => [
                'title' => 'Push mobile',
                'help' => 'Envoyer les alertes aux appareils iOS et Android enregistrés.',
            ],
            'email' => [
                'title' => 'E-mail',
                'help' => 'Envoyer les alertes à l’adresse e-mail vérifiée de votre compte.',
                'unverified' => 'Vérifiez l’adresse e-mail de votre compte avant d’activer les alertes par e-mail.',
            ],
        ],
    ],
];
