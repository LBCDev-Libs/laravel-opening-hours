<?php

declare(strict_types=1);

namespace LBCDev\OpeningHours\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use LBCDev\OpeningHours\Models\OpeningHourException;

class OpeningHourExceptionFactory extends Factory
{
    protected $model = OpeningHourException::class;

    public function definition(): array
    {
        return [
            'date' => $this->faker->date(),
            'day_type' => 'closed',
        ];
    }
}
