<?php

declare(strict_types=1);

// Only the entries that the application uses. Every other key falls back to English.
return [
    'notification_settings' => [
        'test' => [
            'messages' => [
                'failed' => 'Non è stato possibile inviare la notifica di prova :channel. Controlla la configurazione salvata del canale e riprova.',
            ],
            'payload' => [
                'title' => 'Notifica di prova di WebGuard',
                'message' => 'Il tuo canale di notifica :channel è configurato correttamente.',
            ],
        ],
        'channels' => [
            'slack' => [
                'title' => 'Slack',
                'help' => 'Usa un URL webhook in entrata di Slack.',
            ],
            'telegram' => [
                'title' => 'Telegram',
                'help' => 'Inserisci il token del bot e l’ID della chat di destinazione.',
            ],
            'discord' => [
                'title' => 'Discord',
                'help' => 'Usa un URL webhook di Discord.',
            ],
            'teams' => [
                'title' => 'Microsoft Teams',
                'help' => 'Usa un URL webhook in entrata di Microsoft Teams.',
            ],
            'webhook' => [
                'title' => 'Webhook',
                'help' => 'Invia il contenuto della notifica a un endpoint HTTP a tua scelta.',
            ],
            'mobile_push' => [
                'title' => 'Notifiche push',
                'help' => 'Invia gli avvisi ai dispositivi iOS e Android registrati.',
            ],
            'email' => [
                'title' => 'E-mail',
                'help' => 'Invia gli avvisi all’indirizzo e-mail verificato del tuo account.',
                'unverified' => 'Verifica l’indirizzo e-mail del tuo account prima di attivare gli avvisi via e-mail.',
            ],
        ],
    ],
];
