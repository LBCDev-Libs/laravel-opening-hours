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

        Schema::create($tables['opening_hours'], function (Blueprint $table) {
            $table->id();
            $table->morphs('schedulable', 'oh_owner_index');
            $table->unsignedTinyInteger('weekday');
            $table->unsignedSmallInteger('opens_minute');
            $table->unsignedSmallInteger('closes_minute');
            $table->boolean('is_all_day')->default(false);
            $table->timestamps();
        });

        Schema::create($tables['opening_hour_exceptions'], function (Blueprint $table) {
            $table->id();
            $table->morphs('schedulable', 'ohe_owner_index');
            $table->date('date');
            $table->string('day_type');
            $table->json('ranges')->nullable();
            $table->text('reason')->nullable();
            $table->timestamps();
            $table->unique(['schedulable_type', 'schedulable_id', 'date'], 'ohe_owner_date_unique');
        });
    }

    public function down(): void
    {
        $tables = config('opening-hours.table_names');
        Schema::dropIfExists($tables['opening_hour_exceptions']);
        Schema::dropIfExists($tables['opening_hours']);
    }
};
