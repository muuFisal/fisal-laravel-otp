<?php

namespace Fisal\Otp;

use Fisal\Otp\Commands\CleanOtps;
use Illuminate\Support\ServiceProvider;

class OtpServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/config/otp.php', 'otp');

        $this->app->singleton(Otp::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__ . '/database/migrations');
        $this->loadTranslationsFrom(__DIR__ . '/lang', 'otp');

        // Registered outside the console too, so Artisan::call('otp:clean') works from HTTP requests.
        $this->commands([
            CleanOtps::class,
        ]);

        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__ . '/config/otp.php' => config_path('otp.php'),
            ], 'otp-config');

            $this->publishes([
                __DIR__ . '/database/migrations' => database_path('migrations'),
            ], 'otp-migrations');

            $this->publishes([
                __DIR__ . '/lang' => $this->app->langPath('vendor/otp'),
            ], 'otp-translations');
        }
    }
}
