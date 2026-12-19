<?php

declare(strict_types=1);

namespace LBCDev\OpeningHours\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use LBCDev\ScheduleCore\Exceptions\InvalidScheduleException;
use LBCDev\ScheduleCore\Schedule;
use LBCDev\ScheduleCore\ValueObjects\Period;
use LBCDev\ScheduleCore\ValueObjects\WeeklySchedule;

class ValidOpeningPeriods implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_array($value)) {
            $fail('opening-hours::validation.invalid_period')->translate();

            return;
        }

        try {
            $periods = [];
            foreach ($value as $row) {
                if (! is_array($row)) {
                    $fail('opening-hours::validation.invalid_period')->translate();

                    return;
                }
                $periods[] = Period::fromArray($row);
            }

            new Schedule(new WeeklySchedule, periods: $periods);
        } catch (InvalidScheduleException $error) {
            $fail('opening-hours::validation.'.$error->getErrorCode())->translate();
        }
    }
}
