<?php

declare(strict_types=1);

// Only the entries that public emails need. Every other key falls back to English.
return [
    'status_messages' => [
        'up' => 'Lo stato del monitor :name è passato a UP',
        'down' => 'Lo stato del monitor :name è passato a DOWN',
    ],
    'alert_messages' => [
        'status_down' => ':name (:target) ora NON È RAGGIUNGIBILE.',
        'status_up' => ':name (:target) è di nuovo RAGGIUNGIBILE.',
        'performance_degraded' => 'Le prestazioni di :name (:target) sono peggiorate.',
        'performance_recovered' => 'Le prestazioni di :name (:target) sono tornate alla normalità.',
        'flapping' => ':name cambia stato di continuo. Le notifiche vengono raggruppate finché lo stato non resta stabile.',
        'escalation' => ':name non è ancora raggiungibile; livello di escalation :step.',
        'ssl_subject' => 'Certificato SSL',
        'domain_subject' => 'Registrazione del dominio',
        'expiry_unknown' => ':subject di :name (:target): data di scadenza sconosciuta.',
        'expired' => ':subject di :name (:target): scadenza superata il :expires_at.',
        'expiring' => ':subject di :name (:target): scade tra :days giorni, il :expires_at.',
    ],
    'regional_consensus' => [
        'message' => 'Incidente (:classification): controllo fallito in :failed_count delle :reporting posizioni che hanno risposto. Errori richiesti: :required su :total posizioni selezionate. Con errore: :failed_locations. Senza risultati: :unavailable_locations.',
        'none' => 'nessuna',
        'statuses' => [
            'regional' => 'Interruzione regionale',
            'global' => 'Interruzione globale',
        ],
        'availability' => [
            'stale' => 'non aggiornato',
            'missing' => 'mancante',
        ],
    ],
    'ssl_messages' => [
        'expiring' => 'Il certificato SSL di :name sta per scadere.',
        'expired' => 'Il certificato SSL di :name è scaduto.',
    ],
    'domain_messages' => [
        'expiring' => 'Il dominio :name sta per scadere.',
        'expired' => 'Il dominio :name è scaduto.',
    ],
    'performance_messages' => [
        'degraded' => 'Il tempo di risposta di :name da :location è di :current_ms ms, :increase_percent% sopra la mediana storica di :baseline_ms ms.',
        'recovered' => 'Il tempo di risposta di :name da :location è tornato a :current_ms ms, con una mediana storica di :baseline_ms ms.',
    ],
];
