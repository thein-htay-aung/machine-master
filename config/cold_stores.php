<?php

return [
    'api_key' => env('COLD_STORE_API_KEY'),
    'history_interval_minutes' => 5,

    'stores' => [
        'cs_1_chill_pv' => 'Cold Store-1 (Chill Room)',
        'cs_1_cold_pv' => 'Cold Store-1 (Cold Room)',
        'cs_2_pv' => 'Cold Store-2',
        'cs_3_pv' => 'Cold Store-3',
        'cs_4_pv' => 'Cold Store-4',
        'cs_5_pv' => 'Cold Store-5',
    ],
    'equipment_groups' => [
        'cs_1_chill_a' => ['store' => 'cs_1_chill_pv', 'label' => 'A'],
        'cs_1_chill_b' => ['store' => 'cs_1_chill_pv', 'label' => 'B'],
        'cs_1_cold_a' => ['store' => 'cs_1_cold_pv', 'label' => 'A'],
        'cs_1_cold_b' => ['store' => 'cs_1_cold_pv', 'label' => 'B'],
        'cs_2' => ['store' => 'cs_2_pv', 'label' => ''],
        'cs_3' => ['store' => 'cs_3_pv', 'label' => ''],
        'cs_4' => ['store' => 'cs_4_pv', 'label' => ''],
        'cs_5' => ['store' => 'cs_5_pv', 'label' => ''],
    ],
];
