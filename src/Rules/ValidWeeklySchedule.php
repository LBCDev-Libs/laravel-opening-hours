<?php

declare(strict_types=1);

namespace LBCDev\OpeningHours\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use LBCDev\ScheduleCore\Exceptions\InvalidScheduleException;
use LBCDev\ScheduleCore\ValueObjects\WeeklySchedule;

class ValidWeeklySchedule implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_array($value)) {
            $fail('opening-hours::validation.invalid_schedule')->translate();

            return;
        }

        try {
            WeeklySchedule::fromArray($value);
        } catch (InvalidScheduleException $error) {
            $fail('opening-hours::validation.'.$error->getErrorCode())->translate();
        }
    }
}
