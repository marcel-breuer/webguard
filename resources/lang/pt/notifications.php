<?php

declare(strict_types=1);

// Only the entries that the application uses. Every other key falls back to English.
return [
    'read' => 'Lida',
    'status' => [
        'success' => 'Bem-sucedido',
        'redirect' => 'Redirecionamento',
        'client_error' => 'Erro do cliente',
        'server_error' => 'Erro do servidor',
        'unknown' => 'Desconhecido',
        'maintenance' => 'Manutenção',
    ],
    'status_change' => [
        'up' => 'Última mudança de status: monitor recuperado.',
        'down' => 'Última mudança de status: monitor fora do ar.',
        'unknown' => 'Última mudança de status: status desconhecido.',
        'maintenance' => 'Última mudança de status: monitor em manutenção.',
    ],
    'status_messages' => [
        'up' => 'O status do monitor :name mudou para UP',
        'down' => 'O status do monitor :name mudou para DOWN',
    ],
    'alert_messages' => [
        'status_down' => ':name (:target) agora está FORA DO AR.',
        'status_up' => ':name (:target) está NO AR novamente.',
        'performance_degraded' => 'O desempenho de :name (:target) piorou.',
        'performance_recovered' => 'O desempenho de :name (:target) voltou ao normal.',
        'flapping' => ':name muda de status repetidamente. As notificações ficam agrupadas até que o status permaneça estável.',
        'escalation' => ':name continua fora do ar; etapa de escalonamento :step.',
        'ssl_subject' => 'Certificado SSL',
        'domain_subject' => 'Registro de domínio',
        'expiry_unknown' => ':subject de :name (:target): data de expiração desconhecida.',
        'expired' => ':subject de :name (:target): expirou em :expires_at.',
        'expiring' => ':subject de :name (:target): expira em :days dias, em :expires_at.',
    ],
    'regional_consensus' => [
        'message' => 'Incidente (:classification): a verificação falhou em :failed_count dos :reporting locais que responderam. Falhas necessárias: :required de :total locais selecionados. Com falha: :failed_locations. Sem resultados: :unavailable_locations.',
        'none' => 'nenhum',
        'statuses' => [
            'regional' => 'Interrupção regional',
            'global' => 'Interrupção global',
        ],
        'availability' => [
            'stale' => 'desatualizado',
            'missing' => 'ausente',
        ],
    ],
    'ssl_messages' => [
        'expiring' => 'O certificado SSL de :name expira em breve.',
        'expired' => 'O certificado SSL de :name expirou.',
    ],
    'domain_messages' => [
        'expiring' => 'O domínio :name expira em breve.',
        'expired' => 'O domínio :name expirou.',
    ],
    'performance_messages' => [
        'degraded' => 'O tempo de resposta de :name em :location é de :current_ms ms, :increase_percent% acima da mediana histórica de :baseline_ms ms.',
        'recovered' => 'O tempo de resposta de :name em :location voltou a :current_ms ms, com mediana histórica de :baseline_ms ms.',
    ],
];
