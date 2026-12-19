<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $tables = config('opening-hours.table_names');

        Schema::table($tables['opening_hour_exceptions'], function (Blueprint $table): void {
            $table->date('end_date')->nullable();
            $table->unique(['schedulable_type', 'schedulable_id', 'date', 'end_date'], 'ohe_owner_range_unique');
            $table->dropUnique('ohe_owner_date_unique');
        });

        Schema::create($tables['opening_hour_periods'] ?? 'opening_hour_periods', function (Blueprint $table): void {
            $table->id();
            $table->morphs('schedulable', 'ohp_owner_index');
            $table->string('name');
            $table->string('kind');
            $table->string('starts_on', 10);
            $table->string('ends_on', 10);
            $table->json('weekly');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        $tables = config('opening-hours.table_names');

        // Restore uniqueness before dropping data in case several intervals share a start.
        Schema::table($tables['opening_hour_exceptions'], function (Blueprint $table): void {
            $table->unique(['schedulable_type', 'schedulable_id', 'date'], 'ohe_owner_date_unique');
            $table->dropUnique('ohe_owner_range_unique');
            $table->dropColumn('end_date');
        });

        Schema::dropIfExists($tables['opening_hour_periods'] ?? 'opening_hour_periods');
    }
};
