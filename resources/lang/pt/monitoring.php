<?php

declare(strict_types=1);

// Only the entries that the application uses. Every other key falls back to English.
return [
    'form' => [
        'public_label' => 'Status público',
        'public_label_enabled' => 'Ativar status público',
    ],
    'messages' => [
        'limit_reached' => 'Você atingiu seu limite de monitores.',
    ],
    'validation' => [
        'target_invalid_domain' => 'O campo :attribute deve ser um nome de domínio válido para o tipo :type.',
        'check_interval_invalid_config' => 'O intervalo de verificação só pode ser escolhido para monitores HTTP ou Palavra-chave.',
        'check_interval_invalid_value' => 'Escolha um intervalo de 1, 5, 10, 15, 30 ou 60 minutos.',
        'expected_http_statuses_invalid_config' => 'Os códigos de status HTTP esperados só valem para monitores HTTP ou Palavra-chave.',
        'expected_http_statuses_invalid_format' => 'Os códigos de status HTTP esperados devem ser valores ou intervalos crescentes entre 100 e 599, por exemplo 200-299, 204.',
        'response_time_threshold_invalid_config' => 'Os alertas de tempo de resposta só valem para monitores HTTP ou Palavra-chave.',
        'dns_record_type_invalid_config' => 'O tipo de registro DNS só vale para monitores de Registro DNS.',
        'dns_expected_values_invalid_config' => 'Os valores DNS esperados só valem para monitores de Registro DNS.',
        'dns_expected_values_invalid_format' => 'Os valores DNS esperados devem conter pelo menos um valor válido para o tipo de registro selecionado.',
        'dns_expected_values_too_many' => 'Os valores DNS esperados podem conter no máximo 50 valores.',
        'server_health_threshold_invalid_config' => 'Os limites de integridade do servidor só valem para monitores de Integridade do servidor.',
        'server_health_threshold_required' => 'Os limites são obrigatórios para monitores de Integridade do servidor.',
        'server_health_threshold_range' => 'Os limites de integridade do servidor devem ser números entre 1 e 100 por cento.',
        'headers_invalid_format' => 'Os cabeçalhos devem ser enviados como um array.',
        'headers_invalid_json' => 'Os cabeçalhos devem estar em formato JSON válido.',
    ],
];
