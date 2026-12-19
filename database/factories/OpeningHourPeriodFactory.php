<?php

declare(strict_types=1);

namespace LBCDev\OpeningHours\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use LBCDev\OpeningHours\Models\OpeningHourPeriod;
use LBCDev\ScheduleCore\ValueObjects\DaySchedule;
use LBCDev\ScheduleCore\ValueObjects\WeeklySchedule;

class OpeningHourPeriodFactory extends Factory
{
    protected $model = OpeningHourPeriod::class;

    public function definition(): array
    {
        return [
            'name' => $this->faker->word(),
            'kind' => 'yearly',
            'starts_on' => '06-15',
            'ends_on' => '09-15',
            'weekly' => (new WeeklySchedule([1 => DaySchedule::allDay()]))->toArray(),
        ];
    }
}
