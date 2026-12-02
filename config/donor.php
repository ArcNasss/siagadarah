<?php

return [
    // TODO: Confirm operational matching radii with the service owner.
    'matching_radius_waves_km' => [5, 15, 30],
    // TODO: Confirm how many invitations may be sent in each wave.
    'donors_per_wave' => 50,
    // TODO: Confirm the delay between invitation waves.
    'wave_delay_minutes' => 2,
    // TODO: Confirm the length of an OTW reservation.
    'otw_lock_minutes' => 60,
    // TODO: Confirm the donor cooldown duration.
    'cooldown_days' => 56,
    // TODO: Confirm how long a donor may keep an invitation before it expires.
    'response_window_minutes' => 15,
    'no_show_penalty' => 15,
    'screening' => [
        'version' => '2026-01-v1',
        'questions' => [
            ['id' => 'sehat', 'text' => 'Apakah kamu merasa sehat hari ini?', 'pass_answer' => true],
            ['id' => 'demam', 'text' => 'Apakah kamu demam dalam 7 hari terakhir?', 'pass_answer' => false],
            ['id' => 'obat', 'text' => 'Apakah kamu sedang minum antibiotik atau obat tertentu?', 'pass_answer' => false],
            ['id' => 'tidur', 'text' => 'Apakah tadi malam kamu tidur kurang dari 5 jam?', 'pass_answer' => false],
            ['id' => 'hamil', 'text' => 'Apakah kamu sedang hamil atau menyusui?', 'pass_answer' => false, 'only_gender' => 'P'],
            ['id' => 'donor', 'text' => 'Apakah kamu mendonorkan darah dalam 8 minggu terakhir?', 'pass_answer' => false],
        ],
    ],
];
