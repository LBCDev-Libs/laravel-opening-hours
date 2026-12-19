<?php

declare(strict_types=1);

namespace LBCDev\OpeningHours\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use LBCDev\OpeningHours\Database\Factories\OpeningHourPeriodFactory;
use LBCDev\ScheduleCore\ValueObjects\Period;

class OpeningHourPeriod extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'kind', 'starts_on', 'ends_on', 'weekly'];

    protected $casts = ['weekly' => 'array'];

    public function getTable(): string
    {
        return $this->table ?? config('opening-hours.table_names.opening_hour_periods', 'opening_hour_periods');
    }

    public function schedulable(): MorphTo
    {
        return $this->morphTo();
    }

    public function toPeriod(): Period
    {
        return Period::fromArray([
            'name' => $this->name,
            'type' => $this->kind,
            'start' => $this->starts_on,
            'end' => $this->ends_on,
            'weekly' => $this->weekly,
        ]);
    }

    protected static function newFactory(): OpeningHourPeriodFactory
    {
        return OpeningHourPeriodFactory::new();
    }
}
