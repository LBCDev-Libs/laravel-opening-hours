<?php

declare(strict_types=1);

return [
    'invalid_period' => 'La definición de temporada no es válida.',
    'invalid_exception' => 'La definición de excepción no es válida.',
    'invalid_date' => 'Usa una fecha válida en formato AAAA-MM-DD o MM-DD para temporadas anuales.',
    'invalid_date_range' => 'El fin no puede ser anterior al inicio y las excepciones admiten hasta 366 días.',
    'duplicate_date' => 'Hay dos excepciones con el mismo intervalo.',
    'overlapping_exceptions' => 'Se solapan excepciones de igual duración.',
    'overlapping_periods' => 'Se solapan temporadas del mismo tipo.',
    'invalid_timezone' => 'La zona horaria no es válida.',
    'invalid_schedule' => 'El horario semanal debe contener definiciones de días.',
    'invalid_day' => 'El día debe ser un número ISO del 1 al 7.',
    'invalid_type' => 'El tipo de día debe ser closed, all_day o custom.',
    'empty_ranges' => 'Un día personalizado requiere al menos una franja.',
    'invalid_range' => 'Solo los días personalizados admiten franjas formadas por dos horas.',
    'invalid_time' => 'Usa el formato HH:MM entre 00:00 y 24:00.',
    'range_order' => 'La apertura y el cierre deben ser distintos.',
    'overlap' => 'Las franjas horarias se solapan.',
];
