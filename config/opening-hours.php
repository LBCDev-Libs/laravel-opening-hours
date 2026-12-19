<?php

declare(strict_types=1);

use LBCDev\OpeningHours\Models\OpeningHour;
use LBCDev\OpeningHours\Models\OpeningHourException;
use LBCDev\OpeningHours\Models\OpeningHourPeriod;

return [
    'timezone' => null,
    'when_no_schedule' => 'open',
    'load_migrations' => true,
    'table_names' => [
        'opening_hours' => 'opening_hours',
        'opening_hour_exceptions' => 'opening_hour_exceptions',
        'opening_hour_periods' => 'opening_hour_periods',
    ],
    'models' => [
        'opening_hour' => OpeningHour::class,
        'opening_hour_exception' => OpeningHourException::class,
        'opening_hour_period' => OpeningHourPeriod::class,
    ],
];
