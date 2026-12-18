<?php

return [
    'invalid_schedule' => 'The weekly schedule must contain day definitions.',
    'invalid_day' => 'The ISO weekday must be a number from 1 to 7.',
    'invalid_type' => 'The day type must be closed, all_day or custom.',
    'empty_ranges' => 'A custom day requires at least one time range.',
    'invalid_range' => 'Only custom days accept ranges consisting of two times.',
    'invalid_time' => 'Use HH:MM between 00:00 and 24:00.',
    'range_order' => 'Opening time must precede closing time.',
    'overlap' => 'Time ranges overlap.',
];
