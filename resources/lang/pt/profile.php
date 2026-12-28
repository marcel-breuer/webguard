<?php

declare(strict_types=1);

// Only the entries that the application uses. Every other key falls back to English.
return [
    'notification_settings' => [
        'test' => [
            'messages' => [
                'failed' => 'Não foi possível enviar a notificação de teste :channel. Confira a configuração salva do canal e tente novamente.',
            ],
            'payload' => [
                'title' => 'Notificação de teste do WebGuard',
                'message' => 'Seu canal de notificação :channel está configurado corretamente.',
            ],
        ],
        'channels' => [
            'slack' => [
                'title' => 'Slack',
                'help' => 'Use uma URL de webhook de entrada do Slack.',
            ],
            'telegram' => [
                'title' => 'Telegram',
                'help' => 'Informe o token do bot e o ID do chat de destino.',
            ],
            'discord' => [
                'title' => 'Discord',
                'help' => 'Use uma URL de webhook do Discord.',
            ],
            'teams' => [
                'title' => 'Microsoft Teams',
                'help' => 'Use uma URL de webhook de entrada do Microsoft Teams.',
            ],
            'webhook' => [
                'title' => 'Webhook',
                'help' => 'Envie o conteúdo da notificação para um endpoint HTTP de sua escolha.',
            ],
            'mobile_push' => [
                'title' => 'Push no celular',
                'help' => 'Enviar alertas aos dispositivos iOS e Android registrados.',
            ],
            'email' => [
                'title' => 'E-mail',
                'help' => 'Enviar alertas para o endereço de e-mail verificado da sua conta.',
                'unverified' => 'Confirme o endereço de e-mail da sua conta antes de ativar os alertas por e-mail.',
            ],
        ],
    ],
];
