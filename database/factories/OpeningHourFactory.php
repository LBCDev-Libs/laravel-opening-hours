<?php

declare(strict_types=1);

namespace LBCDev\OpeningHours\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use LBCDev\OpeningHours\Models\OpeningHour;

class OpeningHourFactory extends Factory
{
    protected $model = OpeningHour::class;

    public function definition(): array
    {
        return [
            'weekday' => $this->faker->numberBetween(1, 7),
            'opens_minute' => 540,
            'closes_minute' => 840,
        ];
    }
}
