<?php

declare(strict_types=1);

// Only the entries that the application uses. Every other key falls back to English.
return [
    'form' => [
        'public_label' => 'Estado público',
        'public_label_enabled' => 'Activar estado público',
    ],
    'messages' => [
        'limit_reached' => 'Has alcanzado tu límite de monitores.',
    ],
    'validation' => [
        'target_invalid_domain' => 'El campo :attribute debe ser un nombre de dominio válido para el tipo :type.',
        'check_interval_invalid_config' => 'El intervalo de comprobación solo se puede elegir en monitores HTTP o de palabra clave.',
        'check_interval_invalid_value' => 'Elige un intervalo de comprobación de 1, 5, 10, 15, 30 o 60 minutos.',
        'expected_http_statuses_invalid_config' => 'Los códigos de estado HTTP esperados solo son válidos en monitores HTTP o de palabra clave.',
        'expected_http_statuses_invalid_format' => 'Los códigos de estado HTTP esperados deben ser valores o rangos ascendentes entre 100 y 599, por ejemplo 200-299, 204.',
        'response_time_threshold_invalid_config' => 'Las alertas de tiempo de respuesta solo son válidas en monitores HTTP o de palabra clave.',
        'dns_record_type_invalid_config' => 'El tipo de registro DNS solo es válido en monitores de registro DNS.',
        'dns_expected_values_invalid_config' => 'Los valores DNS esperados solo son válidos en monitores de registro DNS.',
        'dns_expected_values_invalid_format' => 'Los valores DNS esperados deben incluir al menos un valor válido para el tipo de registro seleccionado.',
        'dns_expected_values_too_many' => 'Los valores DNS esperados pueden contener como máximo 50 valores.',
        'server_health_threshold_invalid_config' => 'Los umbrales de estado del servidor solo son válidos en monitores de estado del servidor.',
        'server_health_threshold_required' => 'Los umbrales son obligatorios en los monitores de estado del servidor.',
        'server_health_threshold_range' => 'Los umbrales de estado del servidor deben ser números entre 1 y 100 por ciento.',
        'headers_invalid_format' => 'Las cabeceras deben enviarse como un array.',
        'headers_invalid_json' => 'Las cabeceras deben ser JSON válido.',
    ],
];
