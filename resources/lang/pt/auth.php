<?php

declare(strict_types=1);

// Only the entries that the application uses. Every other key falls back to English.
return [
    'failed' => 'Essas credenciais não correspondem a nenhuma conta.',
    'password' => 'A senha está incorreta.',
    'throttle' => 'Muitas tentativas de login. Tente novamente em :seconds segundos.',
    'suspended' => 'Sua conta foi suspensa. Entre em contato com o suporte.',
    'suspend_self' => 'Você não pode suspender sua própria conta.',
    'suspend_demo' => 'Contas de demonstração não podem ser suspensas.',
    'register' => [
        'captcha_required' => 'Preencha a verificação de segurança.',
        'captcha_invalid' => 'A verificação de segurança está incorreta. Tente novamente.',
    ],
    'verify_email' => [
        'link_sent' => 'Um novo link de confirmação foi enviado para o endereço de e-mail informado no cadastro.',
    ],
    'guest_login' => [
        'no_guest_user_found' => 'Nenhum usuário de demonstração encontrado.',
    ],
];
