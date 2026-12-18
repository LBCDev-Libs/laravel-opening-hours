<?php

declare(strict_types=1);

namespace LBCDev\OpeningHours\Contracts;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use LBCDev\ScheduleCore\Schedule;
use LBCDev\ScheduleCore\ValueObjects\ScheduleException;
use LBCDev\ScheduleCore\ValueObjects\WeeklySchedule;

interface HasOpeningHours
{
    public function forgetOpeningHours(): void;

    public function openingHours(): MorphMany;

    public function openingHourExceptions(): MorphMany;

    public function weeklySchedule(): WeeklySchedule;

    public function openingHoursTimezone(): string;

    public function schedule(): Schedule;

    public function setWeeklySchedule(WeeklySchedule $horario): void;

    public function addOpeningException(ScheduleException $exception): void;

    public function removeOpeningException(string $date): void;

    public function hasOpeningHours(): bool;

    public function isOpenNow(): bool;

    public function isOpenAt(DateTimeInterface $moment): bool;

    public function openingHoursSummary(?string $locale = null): string;

    public function openingHoursRange(): ?array;

    public function copyOpeningDay(int $desde, array $haciaDias): void;
}
