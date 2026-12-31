<?php

namespace App\Providers;

use Illuminate\Pagination\Paginator;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\URL;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Match the Bootstrap 5 layout used throughout the application.
        Paginator::useBootstrapFive();

        if (config('app.env') === 'local' && str_contains(config('app.url'), 'app.github.dev')) {
        URL::forceRootUrl(config('app.url'));
        URL::forceScheme('https');
        }
    }
}
