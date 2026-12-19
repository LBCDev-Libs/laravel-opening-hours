<?php

declare(strict_types=1);

namespace LBCDev\OpeningHours\Tests;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use LBCDev\OpeningHours\Models\OpeningHourPeriod;
use LBCDev\OpeningHours\Rules\ValidOpeningExceptions;
use LBCDev\OpeningHours\Rules\ValidOpeningPeriods;
use LBCDev\OpeningHours\Rules\ValidWeeklySchedule;
use LBCDev\ScheduleCore\Exceptions\InvalidScheduleException;
use LBCDev\ScheduleCore\ValueObjects\DaySchedule;
use LBCDev\ScheduleCore\ValueObjects\Period;
use LBCDev\ScheduleCore\ValueObjects\ScheduleException;
use LBCDev\ScheduleCore\ValueObjects\WeeklySchedule;

class SeasonalOpeningHoursTest extends TestCase
{
    private function summer(): Period
    {
        $week = new WeeklySchedule(array_fill(1, 5, DaySchedule::custom(['08:00-15:00'])));

        return Period::yearly('Verano', '06-15', '09-15', $week);
    }

    public function test_night_belongs_to_friday_even_if_saturday_is_closed(): void
    {
        $week = new WeeklySchedule([5 => DaySchedule::custom(['22:00-02:00'])]);
        $venue = Venue::create();
        $venue->setWeeklySchedule($week);
        $venue->addOpeningException(new ScheduleException('2025-01-11', DaySchedule::closed()));
        $venue = $venue->fresh();

        $this->assertDatabaseHas('opening_hours', ['weekday' => 5, 'opens_minute' => 1320, 'closes_minute' => 1560]);
        $this->assertSame($week->toArray(), $venue->weeklySchedule()->toArray());
        $this->assertSame('V 22:00–02:00', $venue->openingHoursSummary('es'));
        $this->assertSame([22, 26], $venue->openingHoursRange());
        $this->assertTrue($venue->isOpenAt(Carbon::parse('2025-01-11 01:59 UTC')));
        $this->assertFalse($venue->isOpenAt(Carbon::parse('2025-01-11 02:00 UTC')));
        $this->assertTrue(Validator::make(['week' => $week->toArray()], ['week' => new ValidWeeklySchedule])->passes());
    }

    public function test_period_round_trip_and_precedence(): void
    {
        $venue = Venue::create();
        $base = new WeeklySchedule([1 => DaySchedule::allDay()]);
        $venue->setWeeklySchedule($base);
        $july = Period::between('Julio', '2025-07-01', '2025-07-31', $base);
        $venue->setOpeningPeriods([$this->summer(), $july]);
        $venue->addOpeningException(new ScheduleException('2025-07-07', DaySchedule::closed(), 'Festivo'));
        $venue->addOpeningException(new ScheduleException('2025-07-14', DaySchedule::closed(), 'Obras', '2025-07-21'));
        $venue = $venue->fresh();

        $this->assertEquals([$this->summer(), $july], $venue->openingPeriods());
        $this->assertSame('weekly', $venue->resolveDate('2025-06-02')['source']);
        $this->assertSame('Verano', $venue->resolveDate('2025-06-16')['name']);
        $this->assertSame('Julio', $venue->resolveDate('2025-07-28')['name']);
        $this->assertSame('Obras', $venue->resolveDate('2025-07-21')['name']);
        $this->assertTrue($venue->hoursForDate('2025-07-07')->isClosed());
        $this->assertFalse($venue->isOpenAt(Carbon::parse('2025-07-07 10:00 UTC')));
        $this->assertSame([
            'Verano 15/06–15/09: L–V 08:00–15:00',
            'Julio 01/07/2025–31/07/2025: L 24 h',
        ], $venue->openingPeriodsSummary('es'));
        $this->assertSame('Verano 06/15–09/15: Mon–Fri 08:00–15:00', $venue->openingPeriodsSummary('en')[0]);
    }

    public function test_christmas_closure_and_individual_openings_are_independent(): void
    {
        $venue = Venue::create();
        $range = new ScheduleException('2025-12-24', DaySchedule::closed(), 'Navidad', '2025-12-31');
        $venue->addOpeningException($range);
        $this->assertFalse($venue->isOpenAt(Carbon::parse('2025-12-27 10:00 UTC')));
        $venue->addOpeningException(new ScheduleException('2025-12-24', DaySchedule::allDay()));
        $venue->addOpeningException(new ScheduleException('2025-12-28', DaySchedule::allDay(), 'Guardia'));
        $venue = $venue->fresh();
        $this->assertEquals($range, $venue->schedule()->exceptionFor('2025-12-31'));
        $this->assertTrue($venue->isOpenAt(Carbon::parse('2025-12-28 10:00 UTC')));
        $this->assertFalse($venue->isOpenNow());
        $venue->removeOpeningException('2025-12-24');
        $this->assertSame('Navidad', $venue->resolveDate('2025-12-24')['name']);
        $venue->removeOpeningException('2025-12-24', '2025-12-31');
        $this->assertSame('weekly', $venue->resolveDate('2025-12-24')['source']);
        $this->assertSame('Guardia', $venue->resolveDate('2025-12-28')['name']);
    }

    public function test_periods_invalidate_cache_and_disable_empty_schedule_policy(): void
    {
        $venue = Venue::create();
        $this->assertTrue($venue->isOpenNow());
        $venue->addOpeningPeriod($this->summer());
        $this->assertFalse($venue->isOpenNow());
        $this->assertTrue($venue->isOpenAt(Carbon::parse('2025-06-16 10:00 UTC')));
        $venue->removeOpeningPeriod($venue->openingHourPeriods->first()->id);
        $this->assertTrue($venue->isOpenNow());
        $venue->setOpeningPeriods([$this->summer()]);
        $this->assertFalse($venue->isOpenNow());
        $venue->removeOpeningPeriod('Verano');
        $this->assertSame([], $venue->openingPeriods());
        $period = OpeningHourPeriod::factory()->for($venue, 'schedulable')->create();
        $venue->forgetOpeningHours();
        $this->assertTrue($period->schedulable->is($venue));
        $this->assertCount(1, $venue->openingPeriods());
        $venue->delete();
        $this->assertDatabaseCount('opening_hour_periods', 0);
    }

    public function test_invalid_writes_leave_the_existing_schedule_intact(): void
    {
        $venue = Venue::create();
        $venue->addOpeningPeriod($this->summer());
        $venue->addOpeningException(new ScheduleException('2025-01-01', DaySchedule::closed(), null, '2025-01-03'));
        $venue->addOpeningException(new ScheduleException('2025-01-01', DaySchedule::allDay()));

        foreach ([
            'overlapping_periods' => fn () => $venue->addOpeningPeriod($this->summer()),
            'duplicate_date' => fn () => $venue->addOpeningException(new ScheduleException('2025-01-01', DaySchedule::closed(), null, '2025-01-01')),
            'overlapping_exceptions' => fn () => $venue->addOpeningException(new ScheduleException('2025-01-02', DaySchedule::closed(), null, '2025-01-04')),
        ] as $code => $write) {
            try {
                $write();
                $this->fail('Expected '.$code);
            } catch (InvalidScheduleException $error) {
                $this->assertSame($code, $error->getErrorCode());
            }
        }

        $this->assertDatabaseCount('opening_hour_exceptions', 2);
        $this->assertDatabaseCount('opening_hour_periods', 1);
    }

    public function test_form_rules_validate_whole_lists_and_translate_errors(): void
    {
        $period = $this->summer()->toArray();
        $exception = ['date' => '2025-01-01', 'end_date' => '2025-01-03', 'type' => 'closed'];
        $rules = ['periods' => new ValidOpeningPeriods, 'exceptions' => new ValidOpeningExceptions];
        $this->assertTrue(Validator::make(['periods' => [$period], 'exceptions' => [$exception]], $rules)->passes());

        foreach (['es', 'en'] as $locale) {
            app()->setLocale($locale);
            $errors = Validator::make(['periods' => [$period, $period], 'exceptions' => [$exception, $exception]], $rules)->errors();
            $this->assertSame($locale === 'es' ? 'Se solapan temporadas del mismo tipo.' : 'Periods of the same type overlap.', $errors->first('periods'));
            $this->assertSame($locale === 'es' ? 'Hay dos excepciones con el mismo intervalo.' : 'Two exceptions have the same interval.', $errors->first('exceptions'));
        }

        $exception['end_date'] = '2024-12-31';
        $errors = Validator::make(['exceptions' => [$exception], 'periods' => [null]], $rules)->errors();
        $this->assertSame(trans('opening-hours::validation.invalid_date_range'), $errors->first('exceptions'));
        $this->assertSame(trans('opening-hours::validation.invalid_period'), $errors->first('periods'));
    }

    public function test_migration_preserves_legacy_rows_in_both_directions(): void
    {
        $migration = require __DIR__.'/../database/migrations/2026_12_20_000000_add_ranges_and_periods.php';
        $migration->down();
        $this->assertFalse(Schema::hasColumn('opening_hour_exceptions', 'end_date'));
        $venue = Venue::create();
        $venue->openingHourExceptions()->create(['date' => '2025-01-06', 'day_type' => 'closed', 'reason' => 'Festivo']);
        $migration->up();
        $this->assertSame('Festivo', $venue->resolveDate('2025-01-06')['name']);
        $this->assertDatabaseHas('opening_hour_exceptions', ['end_date' => null]);
        $migration->down();
        $this->assertDatabaseHas('opening_hour_exceptions', ['date' => '2025-01-06', 'reason' => 'Festivo']);
        $this->assertFalse(Schema::hasTable('opening_hour_periods'));
    }
}
