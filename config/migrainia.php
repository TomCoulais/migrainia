<?php

/*
 * Paramètres métier de Migrainia (équivalent des "parameters" Symfony).
 * Les clés sont stockées en base, les libellés sont affichés à l'utilisateur.
 */
return [

    // Adresse de l'écran chrono embarqué dans l'app Android (Capacitor).
    'app_home_url' => env('MIGRAINIA_APP_HOME_URL', 'https://localhost/'),

    // Après ce nombre d'heures, on propose gentiment d'arrêter le chrono.
    'forgotten_stop_hours' => (int) env('MIGRAINIA_FORGOTTEN_STOP_HOURS', 12),

    'symptoms' => [
        'nausea' => 'Nausée',
        'vomiting' => 'Vomissements',
        'aura' => 'Aura',
        'photophobia' => 'Sensibilité à la lumière',
        'phonophobia' => 'Sensibilité au bruit',
        'osmophobia' => 'Sensibilité aux odeurs',
        'dizziness' => 'Vertiges',
        'neck_pain' => 'Douleur à la nuque',
        'fatigue' => 'Fatigue',
    ],

    'triggers' => [
        'stress' => 'Stress',
        'sleep' => 'Manque de sommeil',
        'screens' => 'Écrans',
        'skipped_meal' => 'Repas sauté',
        'dehydration' => 'Déshydratation',
        'alcohol' => 'Alcool',
        'caffeine' => 'Caféine',
        'weather' => 'Météo',
        'menstruation' => 'Règles',
        'noise' => 'Bruit',
        'bright_light' => 'Lumière forte',
        'smell' => 'Odeur forte',
    ],

];
