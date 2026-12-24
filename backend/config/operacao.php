<?php

return [

    'backup_dir' => env('BACKUP_DIR'),

    'backup_max_horas' => (int) env('BACKUP_MAX_HORAS', 26),

    'fila_max_minutos' => [
        'djen' => 180,
        'whatsapp' => 15,
        'default' => 15,
    ],

    'disco_min_percentual' => (int) env('DISCO_MIN_PERCENTUAL', 10),

];
