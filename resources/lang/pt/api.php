<?php

declare(strict_types=1);

// Only the entries that the application uses. Every other key falls back to English.
return [
    'config' => [
        'team_not_manageable' => 'A equipe selecionada é inválida.',
        'invalid_escalation_policy' => 'A política de escalonamento selecionada não pertence à equipe escolhida.',
        'invalid_policy_step' => 'A etapa da política de escalonamento faz referência a um membro, uma escala ou um canal inválido.',
        'policy_has_history' => 'A política de escalonamento não pode ser alterada porque já tem histórico de escalonamentos.',
        'team_groups_unsupported' => 'Os monitores da equipe não podem ser atribuídos a grupos de monitores.',
        'unknown_group_key' => 'Chave de grupo desconhecida: :key',
        'invalid_group' => 'O grupo de monitores selecionado é inválido.',
        'invalid_monitoring' => 'O monitor selecionado é inválido.',
    ],
    'docs' => [
        'heading' => 'Referência da API',
        'description' => 'Consulte os endpoints dos monitores, a autenticação e exemplos de requisição para suas integrações.',
        'link' => 'Abrir a referência da API.',
    ],
];
