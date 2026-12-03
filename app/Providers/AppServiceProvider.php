<?php

namespace App\Providers;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind('current_workspace', function ($app) {
            if (Auth::check()) {
                return Auth::user()->activeWorkspace();
            }
            return null;
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Schema::defaultStringLength(191);

        if (
            !$this->app->runningUnitTests()
            && ($this->app->environment('production') || str_starts_with((string) config('app.url'), 'https://'))
        ) {
            URL::forceScheme('https');
        }
    }
}
