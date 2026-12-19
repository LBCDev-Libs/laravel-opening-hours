<?php

declare(strict_types=1);

namespace LBCDev\OpeningHours\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use LBCDev\OpeningHours\Database\Factories\OpeningHourExceptionFactory;

class OpeningHourException extends Model
{
    use HasFactory;

    protected $fillable = ['date', 'end_date', 'day_type', 'ranges', 'reason'];

    protected $casts = [
        'ranges' => 'array',
    ];

    public function getTable()
    {
        return $this->table ?? config('opening-hours.table_names.opening_hour_exceptions');
    }

    public function schedulable(): MorphTo
    {
        return $this->morphTo();
    }

    protected static function newFactory(): OpeningHourExceptionFactory
    {
        return OpeningHourExceptionFactory::new();
    }
}
