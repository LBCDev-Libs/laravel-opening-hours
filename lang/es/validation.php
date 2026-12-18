<?php

return [
    'invalid_schedule' => 'El horario semanal debe contener definiciones de días.',
    'invalid_day' => 'El día debe ser un número ISO del 1 al 7.',
    'invalid_type' => 'El tipo de día debe ser closed, all_day o custom.',
    'empty_ranges' => 'Un día personalizado requiere al menos una franja.',
    'invalid_range' => 'Solo los días personalizados admiten franjas formadas por dos horas.',
    'invalid_time' => 'Usa el formato HH:MM entre 00:00 y 24:00.',
    'range_order' => 'La apertura debe ser anterior al cierre.',
    'overlap' => 'Las franjas horarias se solapan.',
];
