<?php

declare(strict_types=1);

namespace LBCDev\OpeningHours\Tests;

use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use LBCDev\OpeningHours\Models\OpeningHour;
use LBCDev\OpeningHours\Models\OpeningHourException;
use LBCDev\OpeningHours\Rules\ValidWeeklySchedule;
use LBCDev\ScheduleCore\ValueObjects\DaySchedule;
use LBCDev\ScheduleCore\ValueObjects\ScheduleException;
use LBCDev\ScheduleCore\ValueObjects\WeeklySchedule;

class OpeningHoursTest extends TestCase
{
    private function monday(): WeeklySchedule
    {
        return new WeeklySchedule([1 => DaySchedule::custom(['09:00-14:00'])]);
    }

    public function test_week_round_trip_preserves_types_and_ranges(): void
    {
        $venue = Venue::create();
        $week = new WeeklySchedule([
            1 => DaySchedule::custom(['09:15-14:00', '16:00-18:30']),
            2 => DaySchedule::allDay(),
            3 => DaySchedule::closed(),
            7 => DaySchedule::custom(['00:00-24:00']),
        ]);
        $venue->setWeeklySchedule($week);

        $this->assertDatabaseCount('opening_hours', 4);
        $this->assertDatabaseHas('opening_hours', ['weekday' => 2, 'opens_minute' => 0, 'closes_minute' => 1440]);
        $this->assertSame($week->toArray(), $venue->fresh()->weeklySchedule()->toArray());
        $this->assertSame([0, 24], $venue->openingHoursRange());
    }

    public function test_empty_week_uses_policy_except_on_explicit_dates(): void
    {
        $venue = Venue::create();
        $this->assertFalse($venue->hasOpeningHours());
        $this->assertNull($venue->openingHoursRange());
        $this->assertSame('Sin horario', $venue->openingHoursSummary('es'));
        $this->assertTrue($venue->isOpenNow());
        $venue->addOpeningException(new ScheduleException('2025-01-06', DaySchedule::closed()));
        $this->assertFalse($venue->isOpenNow());
        $venue->removeOpeningException('2025-01-06');

        config(['opening-hours.when_no_schedule' => 'closed']);
        $this->assertFalse($venue->isOpenNow());
        $venue->addOpeningException(new ScheduleException('2025-01-06', DaySchedule::allDay()));
        $this->assertTrue($venue->isOpenNow());
        $this->assertFalse($venue->hasOpeningHours());
    }

    public function test_opening_is_inclusive_and_closing_exclusive(): void
    {
        $venue = Venue::create();
        $venue->setWeeklySchedule($this->monday());
        $this->assertFalse($venue->isOpenAt(Carbon::parse('2025-01-06 08:59 UTC')));
        $this->assertTrue($venue->isOpenNow());
        $this->assertTrue($venue->isOpenAt(Carbon::parse('2025-01-06 13:59 UTC')));
        $this->assertFalse($venue->isOpenAt(Carbon::parse('2025-01-06 14:00 UTC')));
    }

    public function test_exceptions_replace_entire_days_and_can_be_updated_or_removed(): void
    {
        $venue = Venue::create();
        $venue->setWeeklySchedule($this->monday());
        $saturday = Carbon::parse('2025-01-11 10:00 UTC');
        $this->assertFalse($venue->isOpenAt($saturday));
        $venue->addOpeningException(new ScheduleException('2025-01-06', DaySchedule::closed(), 'Festivo'));
        $venue->addOpeningException(new ScheduleException('2025-01-11', DaySchedule::custom(['10:00-12:00'])));
        $this->assertFalse($venue->isOpenNow());
        $this->assertSame('Festivo', $venue->fresh()->schedule()->exceptions['2025-01-06']->reason);
        $this->assertTrue($venue->isOpenAt($saturday));
        $venue->addOpeningException(new ScheduleException('2025-01-11', DaySchedule::closed()));
        $this->assertDatabaseCount('opening_hour_exceptions', 2);
        $this->assertFalse($venue->isOpenAt($saturday));
        $venue->removeOpeningException('2025-01-06');
        $this->assertTrue($venue->isOpenNow());
    }

    public function test_saved_model_timezone_overrides_configuration(): void
    {
        config(['opening-hours.timezone' => 'America/New_York']);
        $venue = Venue::create();
        $venue->setWeeklySchedule($this->monday());
        $this->assertFalse($venue->isOpenNow());
        $venue->update(['timezone' => 'Europe/Madrid']);
        $this->assertTrue($venue->isOpenAt(Carbon::parse('2025-01-06 08:00 UTC')));
    }

    public function test_replacing_a_week_invalidates_memoized_schedule(): void
    {
        $venue = Venue::create();
        $venue->setWeeklySchedule($this->monday());
        $before = $venue->schedule();
        $this->assertSame($before, $venue->schedule());
        $venue->setWeeklySchedule(new WeeklySchedule([2 => DaySchedule::allDay()]));
        $this->assertDatabaseCount('opening_hours', 1);
        $this->assertNotSame($before, $venue->schedule());
        $this->assertFalse($venue->isOpenNow());
        $venue->setWeeklySchedule(new WeeklySchedule);
        $this->assertFalse($venue->hasOpeningHours());
    }

    public function test_failed_replacement_rolls_back_deletion_and_partial_writes(): void
    {
        $venue = Venue::create();
        $venue->setWeeklySchedule($this->monday());
        DB::statement("CREATE TRIGGER reject_wednesday BEFORE INSERT ON opening_hours
            WHEN NEW.weekday = 3 BEGIN SELECT RAISE(ABORT, 'rejected weekday'); END");

        try {
            $venue->setWeeklySchedule(new WeeklySchedule([
                2 => DaySchedule::allDay(),
                3 => DaySchedule::allDay(),
            ]));
            $this->fail('Expected the Wednesday insert to fail.');
        } catch (QueryException $error) {
            $this->assertStringContainsString('rejected weekday', $error->getMessage());
        }

        $this->assertSame($this->monday()->toArray(), $venue->fresh()->weeklySchedule()->toArray());
    }

    public function test_copy_and_translated_summaries(): void
    {
        $venue = Venue::create();
        $venue->setWeeklySchedule($this->monday());
        $venue->copyOpeningDay(1, [2, 3]);
        $this->assertSame([9, 14], $venue->openingHoursRange());
        $this->assertSame('L–X 09:00–14:00', $venue->fresh()->openingHoursSummary('es'));
        $this->assertSame('Mon–Wed 09:00–14:00', $venue->openingHoursSummary('en'));
        $venue->copyOpeningDay(7, [1, 2, 3]);
        $this->assertFalse($venue->hasOpeningHours());
    }

    public function test_validation_translates_overlap(): void
    {
        $rules = ['week' => new ValidWeeklySchedule];
        $this->assertTrue(Validator::make(['week' => $this->monday()->toArray()], $rules)->passes());
        $week = [1 => ['type' => 'custom', 'ranges' => [['09:00', '12:00'], ['11:00', '13:00']]]];

        foreach (['es' => 'Las franjas horarias se solapan.', 'en' => 'Time ranges overlap.'] as $locale => $message) {
            app()->setLocale($locale);
            $validator = Validator::make(['week' => $week], $rules);
            $this->assertSame($message, $validator->errors()->first('week'));
        }
    }

    public function test_deletion_only_cleans_up_the_deleted_owner(): void
    {
        $venue = Venue::create();
        $other = Venue::create();
        $other->setWeeklySchedule($this->monday());
        $hour = OpeningHour::factory()->for($venue, 'schedulable')->create();
        $exception = OpeningHourException::factory()->for($venue, 'schedulable')->create();
        $this->assertTrue($hour->schedulable->is($venue));
        $this->assertTrue($exception->schedulable->is($venue));
        $venue->delete();

        $this->assertDatabaseCount('opening_hour_exceptions', 0);
        $this->assertDatabaseCount('opening_hours', 1);
        $this->assertTrue($other->hasOpeningHours());
    }
}
