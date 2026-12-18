<?php

declare(strict_types=1);

namespace LBCDev\OpeningHours\Tests;

use Illuminate\Database\Eloquent\Model;
use LBCDev\OpeningHours\Concerns\HasOpeningHours;
use LBCDev\OpeningHours\Contracts\HasOpeningHours as OpeningHoursContract;

class Venue extends Model implements OpeningHoursContract
{
    use HasOpeningHours {
        openingHoursTimezone as private defaultTimezone;
    }

    protected $fillable = ['timezone'];

    public function openingHoursTimezone(): string
    {
        return $this->timezone ?? $this->defaultTimezone();
    }
}
