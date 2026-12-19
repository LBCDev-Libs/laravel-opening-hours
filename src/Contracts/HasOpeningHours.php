<?php

declare(strict_types=1);

namespace LBCDev\OpeningHours\Contracts;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use LBCDev\ScheduleCore\Schedule;
use LBCDev\ScheduleCore\ValueObjects\DaySchedule;
use LBCDev\ScheduleCore\ValueObjects\Period;
use LBCDev\ScheduleCore\ValueObjects\ScheduleException;
use LBCDev\ScheduleCore\ValueObjects\WeeklySchedule;

interface HasOpeningHours
{
    public function forgetOpeningHours(): void;

    public function openingHours(): MorphMany;

    public function openingHourExceptions(): MorphMany;

    public function openingHourPeriods(): MorphMany;

    /** @return list<Period> */
    public function openingPeriods(): array;

    /** @param  list<Period>  $periods */
    public function setOpeningPeriods(array $periods): void;

    public function addOpeningPeriod(Period $period): void;

    public function removeOpeningPeriod(int|string $idOrName): void;

    /** @return list<string> */
    public function openingPeriodsSummary(?string $locale = null): array;

    public function resolveDate(string|DateTimeInterface $date): array;

    public function hoursForDate(string|DateTimeInterface $date): DaySchedule;

    public function weeklySchedule(): WeeklySchedule;

    public function openingHoursTimezone(): string;

    public function schedule(): Schedule;

    public function setWeeklySchedule(WeeklySchedule $horario): void;

    public function addOpeningException(ScheduleException $exception): void;

    public function removeOpeningException(string $date, ?string $endDate = null): void;

    public function hasOpeningHours(): bool;

    public function isOpenNow(): bool;

    public function isOpenAt(DateTimeInterface $moment): bool;

    public function openingHoursSummary(?string $locale = null): string;

    public function openingHoursRange(): ?array;

    public function copyOpeningDay(int $desde, array $haciaDias): void;
}
