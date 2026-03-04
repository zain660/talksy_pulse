<?php

namespace TalksyPulse\Chat;

use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Route;

class MessengerServiceProvider extends ServiceProvider
{
    public function register()
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/messenger.php', 'messenger');
    }

    public function boot()
    {
        $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');
        $this->loadViewsFrom(__DIR__ . '/../resources/views', 'messenger');

        $this->registerRoutes();
        $this->registerPublishing();
    }

    protected function registerRoutes()
    {
        $webMiddleware = config('messenger.middleware', ['web', 'auth']);
        $apiMiddleware = config('messenger.api_middleware', ['web', 'auth']);
        $prefix = config('messenger.route_prefix', 'messenger');

        Route::middleware($webMiddleware)
            ->prefix($prefix)
            ->group(__DIR__ . '/../routes/web.php');

        Route::middleware($apiMiddleware)
            ->prefix('api/' . $prefix)
            ->group(__DIR__ . '/../routes/api.php');

        // Broadcasting channel authorization
        require __DIR__ . '/../routes/channels.php';
    }

    protected function registerPublishing()
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__ . '/../config/messenger.php' => config_path('messenger.php'),
            ], 'messenger-config');

            $this->publishes([
                __DIR__ . '/../public' => public_path('vendor/messenger'),
            ], 'messenger-assets');

            $this->publishes([
                __DIR__ . '/../resources/views' => resource_path('views/vendor/messenger'),
            ], 'messenger-views');

            $this->publishes([
                __DIR__ . '/../database/migrations' => database_path('migrations'),
            ], 'messenger-migrations');
        }
    }
}
