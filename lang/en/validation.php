<?php

declare(strict_types=1);

return [
    'invalid_period' => 'Invalid period definition.',
    'invalid_exception' => 'Invalid exception definition.',
    'invalid_date' => 'Use a valid YYYY-MM-DD date or MM-DD for yearly periods.',
    'invalid_date_range' => 'End must not precede start and exceptions may span at most 366 days.',
    'duplicate_date' => 'Two exceptions have the same interval.',
    'overlapping_exceptions' => 'Exceptions of equal length overlap.',
    'overlapping_periods' => 'Periods of the same type overlap.',
    'invalid_timezone' => 'Invalid time zone.',
    'invalid_schedule' => 'The weekly schedule must contain day definitions.',
    'invalid_day' => 'The ISO weekday must be a number from 1 to 7.',
    'invalid_type' => 'The day type must be closed, all_day or custom.',
    'empty_ranges' => 'A custom day requires at least one time range.',
    'invalid_range' => 'Only custom days accept ranges consisting of two times.',
    'invalid_time' => 'Use HH:MM between 00:00 and 24:00.',
    'range_order' => 'Opening and closing times must differ.',
    'overlap' => 'Time ranges overlap.',
];
