<?php

declare(strict_types=1);

// Only the entries that the application uses. Every other key falls back to English.
return [
    'failed' => 'Estas credenciales no coinciden con nuestros registros.',
    'password' => 'La contraseña es incorrecta.',
    'throttle' => 'Demasiados intentos de inicio de sesión. Inténtalo de nuevo en :seconds segundos.',
    'register' => [
        'captcha_required' => 'Completa el control de seguridad.',
        'captcha_invalid' => 'El control de seguridad no es correcto. Inténtalo de nuevo.',
    ],
    'verify_email' => [
        'link_sent' => 'Se ha enviado un nuevo enlace de verificación al correo que indicaste al registrarte.',
    ],
    'guest_login' => [
        'no_guest_user_found' => 'No se ha encontrado ningún usuario de demostración.',
    ],
];
