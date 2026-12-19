<?php

declare(strict_types=1);

namespace LBCDev\OpeningHours\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use LBCDev\ScheduleCore\Exceptions\InvalidScheduleException;
use LBCDev\ScheduleCore\Schedule;
use LBCDev\ScheduleCore\ValueObjects\ScheduleException;
use LBCDev\ScheduleCore\ValueObjects\WeeklySchedule;

class ValidOpeningExceptions implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_array($value)) {
            $fail('opening-hours::validation.invalid_exception')->translate();

            return;
        }

        try {
            $exceptions = [];
            foreach ($value as $row) {
                if (! is_array($row)) {
                    $fail('opening-hours::validation.invalid_exception')->translate();

                    return;
                }
                $exceptions[] = ScheduleException::fromArray($row);
            }

            new Schedule(new WeeklySchedule, exceptions: $exceptions);
        } catch (InvalidScheduleException $error) {
            $fail('opening-hours::validation.'.$error->getErrorCode())->translate();
        }
    }
}
