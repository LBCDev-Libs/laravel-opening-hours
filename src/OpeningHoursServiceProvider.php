<?php

declare(strict_types=1);

namespace LBCDev\OpeningHours;

use Illuminate\Support\ServiceProvider;

class OpeningHoursServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/opening-hours.php', 'opening-hours');
    }

    public function boot(): void
    {
        $root = dirname(__DIR__);
        $this->loadTranslationsFrom($root.'/lang', 'opening-hours');

        if (config('opening-hours.load_migrations')) {
            $this->loadMigrationsFrom($root.'/database/migrations');
        }

        if ($this->app->runningInConsole()) {
            $this->publishes([$root.'/config/opening-hours.php' => config_path('opening-hours.php')], 'opening-hours-config');
            $this->publishes([$root.'/database/migrations' => database_path('migrations')], 'opening-hours-migrations');
            $this->publishes([$root.'/lang' => lang_path('vendor/opening-hours')], 'opening-hours-translations');
        }
    }
}
