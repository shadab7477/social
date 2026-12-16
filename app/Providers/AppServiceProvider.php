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

        if ($this->app->runningUnitTests()) {
            return;
        }

        if ($this->app->runningInConsole()) {
            if ($this->app->environment('production') && str_starts_with((string) config('app.url'), 'https://')) {
                URL::forceScheme('https');
            }
            return;
        }

        $host = strtolower((string) request()->getHost());
        $isLocalHost = in_array($host, ['localhost', '127.0.0.1', '::1'], true)
            || str_ends_with($host, '.test')
            || str_ends_with($host, '.local');

        if (!$isLocalHost && (request()->isSecure() || str_starts_with((string) config('app.url'), 'https://'))) {
            URL::forceScheme('https');
        }
    }
}
