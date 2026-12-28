<?php

declare(strict_types=1);

// Only the entries that the application uses. Every other key falls back to English.
return [
    'config' => [
        'team_not_manageable' => 'El equipo seleccionado no es válido.',
        'invalid_escalation_policy' => 'La política de escalado seleccionada no pertenece al equipo seleccionado.',
        'invalid_policy_step' => 'El paso de la política de escalado hace referencia a un miembro, calendario o canal no válido.',
        'policy_has_history' => 'La política de escalado no se puede modificar porque tiene historial de escalados.',
        'team_groups_unsupported' => 'Los monitores de equipo no se pueden asignar a grupos de monitores.',
        'unknown_group_key' => 'Clave de grupo desconocida: :key',
        'invalid_group' => 'El grupo de monitores seleccionado no es válido.',
        'invalid_monitoring' => 'El monitor seleccionado no es válido.',
    ],
    'docs' => [
        'heading' => 'Referencia de la API',
        'description' => 'Consulta los endpoints de monitorización, la autenticación y ejemplos de solicitudes para tus integraciones.',
        'link' => 'Abrir la referencia de la API.',
    ],
];
