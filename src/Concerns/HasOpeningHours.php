<?php

declare(strict_types=1);

namespace LBCDev\OpeningHours\Concerns;

use DateTimeImmutable;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Carbon;
use LBCDev\OpeningHours\Models\OpeningHourPeriod;
use LBCDev\ScheduleCore\Enums\DayType;
use LBCDev\ScheduleCore\Schedule;
use LBCDev\ScheduleCore\ValueObjects\DaySchedule;
use LBCDev\ScheduleCore\ValueObjects\Period;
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
            $model->openingHourPeriods()->delete();
            $model->forgetOpeningHours();
        });
    }

    public function forgetOpeningHours(): void
    {
        $this->cachedOpeningWeek = null;
        $this->cachedOpeningSchedule = null;
        $this->unsetRelation('openingHours')->unsetRelation('openingHourExceptions')->unsetRelation('openingHourPeriods');
    }

    public function openingHours(): MorphMany
    {
        return $this->morphMany(config('opening-hours.models.opening_hour'), 'schedulable');
    }

    public function openingHourExceptions(): MorphMany
    {
        return $this->morphMany(config('opening-hours.models.opening_hour_exception'), 'schedulable');
    }

    public function openingHourPeriods(): MorphMany
    {
        return $this->morphMany(config('opening-hours.models.opening_hour_period', OpeningHourPeriod::class), 'schedulable');
    }

    /** @return list<Period> */
    public function openingPeriods(): array
    {
        $this->loadMissing('openingHourPeriods');

        return $this->openingHourPeriods->map(static fn (OpeningHourPeriod $row): Period => $row->toPeriod())->values()->all();
    }

    /** @param  list<Period>  $periods */
    public function setOpeningPeriods(array $periods): void
    {
        $this->ensureOpeningHoursOwnerExists();
        new Schedule(new WeeklySchedule, periods: $periods);

        $this->getConnection()->transaction(function () use ($periods): void {
            $this->lockOpeningHoursOwner();
            $this->openingHourPeriods()->delete();
            foreach ($periods as $period) {
                $this->storeOpeningPeriod($period);
            }
        });
        $this->forgetOpeningHours();
    }

    public function addOpeningPeriod(Period $period): void
    {
        $this->ensureOpeningHoursOwnerExists();
        $this->getConnection()->transaction(function () use ($period): void {
            $this->lockOpeningHoursOwner();
            $periods = $this->openingHourPeriods()->get()->map(static fn (OpeningHourPeriod $row): Period => $row->toPeriod());
            new Schedule(new WeeklySchedule, periods: [...$periods, $period]);
            $this->storeOpeningPeriod($period);
        });
        $this->forgetOpeningHours();
    }

    private function storeOpeningPeriod(Period $period): void
    {
        $this->openingHourPeriods()->create([
            'name' => $period->name,
            'kind' => $period->yearly ? 'yearly' : 'between',
            'starts_on' => $period->start,
            'ends_on' => $period->end,
            'weekly' => $period->weekly->toArray(),
        ]);
    }

    public function removeOpeningPeriod(int|string $idOrName): void
    {
        $this->ensureOpeningHoursOwnerExists();
        $this->openingHourPeriods()->where(is_int($idOrName) ? 'id' : 'name', $idOrName)->delete();
        $this->forgetOpeningHours();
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

        return $this->cachedOpeningSchedule = new Schedule(
            $this->weeklySchedule(),
            $this->openingExceptions($this->openingHourExceptions),
            $timezone,
            $this->openingPeriods(),
        );
    }

    /** @return list<ScheduleException> */
    private function openingExceptions(iterable $rows): array
    {
        $exceptions = [];
        foreach ($rows as $row) {
            $exceptions[] = new ScheduleException($row->date, DaySchedule::fromArray([
                'type' => $row->day_type,
                'ranges' => $row->ranges ?? [],
            ]), $row->reason, $row->end_date);
        }

        return $exceptions;
    }

    /** @return array{source: 'exception'|'period'|'weekly', name: ?string, schedule: DaySchedule} */
    public function resolveDate(string|DateTimeInterface $date): array
    {
        return $this->schedule()->resolveDate($date);
    }

    public function hoursForDate(string|DateTimeInterface $date): DaySchedule
    {
        return $this->schedule()->hoursForDate($date);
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
        $this->getConnection()->transaction(function () use ($exception): void {
            $this->lockOpeningHoursOwner();
            $day = $exception->schedule->toArray();
            $this->openingHourExceptions()->updateOrCreate([
                'date' => $exception->date,
                'end_date' => $exception->endDate,
            ], [
                'day_type' => $day['type'],
                'ranges' => $day['ranges'] ?: null,
                'reason' => $exception->reason,
            ]);

            // Validate every row, including intervals hidden by Schedule::$exceptions.
            new Schedule(new WeeklySchedule, $this->openingExceptions($this->openingHourExceptions()->get()));
        });
        $this->forgetOpeningHours();
    }

    private function lockOpeningHoursOwner(): void
    {
        $this->newModelQuery()->whereKey($this->getKey())->lockForUpdate()->firstOrFail();
    }

    private function ensureOpeningHoursOwnerExists(): void
    {
        if (! $this->exists || $this->getKey() === null) {
            throw new LogicException('Save the model before assigning opening hours.');
        }
    }

    public function removeOpeningException(string $date, ?string $endDate = null): void
    {
        $this->ensureOpeningHoursOwnerExists();
        $this->openingHourExceptions()->where('date', $date)->where('end_date', $endDate)->delete();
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
        if (! $schedule->hasSchedule() && $schedule->resolveDate($moment)['source'] === 'weekly') {
            return config('opening-hours.when_no_schedule') === 'open';
        }

        return $schedule->isOpenAt($moment);
    }

    public function openingHoursSummary(?string $locale = null): string
    {
        return $this->summarizeOpeningWeek($this->weeklySchedule(), $this->openingSummaryLabels($locale));
    }

    /** @return list<string> */
    public function openingPeriodsSummary(?string $locale = null): array
    {
        $labels = $this->openingSummaryLabels($locale);
        $parts = [];
        foreach ($this->openingPeriods() as $period) {
            $format = $labels[$period->yearly ? 'yearly' : 'between'];
            $prefix = $period->yearly ? '2000-' : '';
            $parts[] = strtr($labels['period'], [
                ':name' => $period->name,
                ':start' => (new DateTimeImmutable($prefix.$period->start))->format($format),
                ':end' => (new DateTimeImmutable($prefix.$period->end))->format($format),
                ':hours' => $this->summarizeOpeningWeek($period->weekly, $labels),
            ]);
        }

        return $parts;
    }

    private function openingSummaryLabels(?string $locale): array
    {
        $locale ??= app()->getLocale();
        $labels = trans('opening-hours::summary', [], $locale);
        if (! is_array($labels)) {
            $labels = trans('opening-hours::summary', [], 'es');
        }

        return $labels;
    }

    private function summarizeOpeningWeek(WeeklySchedule $week, array $labels): string
    {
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
