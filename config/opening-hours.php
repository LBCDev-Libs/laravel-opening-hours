<?php

use LBCDev\OpeningHours\Models\OpeningHour;
use LBCDev\OpeningHours\Models\OpeningHourException;

return [
    'timezone' => null,
    'when_no_schedule' => 'open',
    'load_migrations' => true,
    'table_names' => [
        'opening_hours' => 'opening_hours',
        'opening_hour_exceptions' => 'opening_hour_exceptions',
    ],
    'models' => [
        'opening_hour' => OpeningHour::class,
        'opening_hour_exception' => OpeningHourException::class,
    ],
];
