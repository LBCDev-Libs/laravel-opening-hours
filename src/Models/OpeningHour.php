<?php

declare(strict_types=1);

namespace LBCDev\OpeningHours\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use LBCDev\OpeningHours\Database\Factories\OpeningHourFactory;

class OpeningHour extends Model
{
    use HasFactory;

    protected $fillable = ['weekday', 'opens_minute', 'closes_minute', 'is_all_day'];

    protected $casts = [
        'weekday' => 'integer',
        'opens_minute' => 'integer',
        'closes_minute' => 'integer',
        'is_all_day' => 'boolean',
    ];

    public function getTable()
    {
        return $this->table ?? config('opening-hours.table_names.opening_hours');
    }

    public function schedulable(): MorphTo
    {
        return $this->morphTo();
    }

    protected static function newFactory(): OpeningHourFactory
    {
        return OpeningHourFactory::new();
    }
}
