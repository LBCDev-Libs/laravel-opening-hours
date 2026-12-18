<?php

declare(strict_types=1);

namespace LBCDev\OpeningHours\Concerns;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Carbon;
use LBCDev\ScheduleCore\Enums\DayType;
use LBCDev\ScheduleCore\Schedule;
use LBCDev\ScheduleCore\ValueObjects\DaySchedule;
use LBCDev\ScheduleCore\ValueObjects\ScheduleException;
use LBCDev\ScheduleCore\ValueObjects\TimeRange;
use LBCDev\ScheduleCore\ValueObjects\WeeklySchedule;
use LogicException;

trait HasOpeningHours
{
    private ?WeeklySchedule $cachedOpeningWeek = null;

    private ?Schedule $cachedOpeningSchedule = null;

    public static function bootHasOpeningHours(): void
    {
        static::saved(static function (self $model) {
            $model->forgetOpeningHours();
        });

        static::deleted(static function (self $model) {
            if (method_exists($model, 'isForceDeleting') && ! $model->isForceDeleting()) {
                return;
            }

            $model->openingHours()->delete();
            $model->openingHourExceptions()->delete();
            $model->forgetOpeningHours();
        });
    }

    public function forgetOpeningHours(): void
    {
        $this->cachedOpeningWeek = null;
        $this->cachedOpeningSchedule = null;
        $this->unsetRelation('openingHours')->unsetRelation('openingHourExceptions');
    }

    public function openingHours(): MorphMany
    {
        return $this->morphMany(config('opening-hours.models.opening_hour'), 'schedulable');
    }

    public function openingHourExceptions(): MorphMany
    {
        return $this->morphMany(config('opening-hours.models.opening_hour_exception'), 'schedulable');
    }

    public function weeklySchedule(): WeeklySchedule
    {
        if ($this->cachedOpeningWeek !== null) {
            return $this->cachedOpeningWeek;
        }

        $this->loadMissing('openingHours');
        $days = [];
        foreach ($this->openingHours->groupBy('weekday') as $weekday => $rows) {
            $days[$weekday] = $rows->count() === 1 && $rows->first()->is_all_day
                ? DaySchedule::allDay()
                : DaySchedule::custom($rows->map(
                    static fn ($row) => new TimeRange($row->opens_minute, $row->closes_minute)
                )->all());
        }

        return $this->cachedOpeningWeek = new WeeklySchedule($days);
    }

    public function openingHoursTimezone(): string
    {
        return config('opening-hours.timezone') ?? config('app.timezone');
    }

    public function schedule(): Schedule
    {
        $timezone = $this->openingHoursTimezone();
        if ($this->cachedOpeningSchedule?->timezone->getName() === $timezone) {
            return $this->cachedOpeningSchedule;
        }

        $this->loadMissing('openingHourExceptions');
        $exceptions = [];
        foreach ($this->openingHourExceptions as $row) {
            $exceptions[] = new ScheduleException($row->date, DaySchedule::fromArray([
                'type' => $row->day_type,
                'ranges' => $row->ranges ?? [],
            ]), $row->reason);
        }

        return $this->cachedOpeningSchedule = new Schedule($this->weeklySchedule(), $exceptions, $timezone);
    }

    public function setWeeklySchedule(WeeklySchedule $horario): void
    {
        $this->ensureOpeningHoursOwnerExists();

        $this->getConnection()->transaction(function () use ($horario) {
            $this->openingHours()->delete();

            for ($weekday = 1; $weekday <= 7; $weekday++) {
                $day = $horario->day($weekday);
                foreach ($day->ranges() as $range) {
                    $this->openingHours()->create([
                        'weekday' => $weekday,
                        'opens_minute' => $range->startMinute,
                        'closes_minute' => $range->endMinute,
                        'is_all_day' => $day->type === DayType::AllDay,
                    ]);
                }
            }
        });

        $this->forgetOpeningHours();
    }

    public function addOpeningException(ScheduleException $exception): void
    {
        $this->ensureOpeningHoursOwnerExists();
        $day = $exception->schedule->toArray();
        $this->openingHourExceptions()->updateOrCreate(['date' => $exception->date], [
            'day_type' => $day['type'],
            'ranges' => $day['ranges'] ?: null,
            'reason' => $exception->reason,
        ]);
        $this->forgetOpeningHours();
    }

    private function ensureOpeningHoursOwnerExists(): void
    {
        if (! $this->exists || $this->getKey() === null) {
            throw new LogicException('Save the model before assigning opening hours.');
        }
    }

    public function removeOpeningException(string $date): void
    {
        $this->ensureOpeningHoursOwnerExists();
        $this->openingHourExceptions()->where('date', $date)->delete();
        $this->forgetOpeningHours();
    }

    public function hasOpeningHours(): bool
    {
        return ! $this->weeklySchedule()->isEmpty();
    }

    public function isOpenNow(): bool
    {
        return $this->isOpenAt(Carbon::now());
    }

    public function isOpenAt(DateTimeInterface $moment): bool
    {
        $schedule = $this->schedule();
        if (! $this->hasOpeningHours()) {
            $date = $schedule->localDate($moment)->format('Y-m-d');
            if (! isset($schedule->exceptions[$date])) {
                return config('opening-hours.when_no_schedule') === 'open';
            }
        }

        return $schedule->isOpenAt($moment);
    }

    public function openingHoursSummary(?string $locale = null): string
    {
        $locale ??= app()->getLocale();
        $labels = trans('opening-hours::summary', [], $locale);
        if (! is_array($labels)) {
            $labels = trans('opening-hours::summary', [], 'es');
        }

        $week = $this->weeklySchedule();
        $parts = [];

        for ($first = 1; $first <= 7; $first = $last + 1) {
            $day = $week->day($first);
            $last = $first;
            while ($last < 7 && $week->day($last + 1) == $day) {
                $last++;
            }

            if ($day->isClosed()) {
                continue;
            }

            $name = $labels['days'][$first];
            if ($last !== $first) {
                $name .= '–'.$labels['days'][$last];
            }

            $hours = $day->type === DayType::AllDay ? $labels['all'] : implode(', ', array_map(
                static fn (TimeRange $range) => $range->start().'–'.$range->end(),
                $day->ranges(),
            ));
            $parts[] = $name.' '.$hours;
        }

        return $parts === [] ? $labels['empty'] : implode('; ', $parts);
    }

    public function openingHoursRange(): ?array
    {
        return $this->weeklySchedule()->openingRange();
    }

    public function copyOpeningDay(int $desde, array $haciaDias): void
    {
        $this->setWeeklySchedule($this->weeklySchedule()->copyDay($desde, $haciaDias));
    }
}
