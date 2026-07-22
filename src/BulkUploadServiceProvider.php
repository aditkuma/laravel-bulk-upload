<?php

namespace Aditkuma\LaravelBulkUpload;

use Aditkuma\LaravelBulkUpload\Contracts\RowProcessor;
use Aditkuma\LaravelBulkUpload\Support\GenericRowProcessor;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class BulkUploadServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/bulk-upload.php', 'bulk-upload');

        // Swap this binding in your own service provider for a domain-specific
        // RowProcessor to customize what happens per row without touching the
        // upload pipeline itself.
        $this->app->bind(RowProcessor::class, GenericRowProcessor::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');

        if (config('bulk-upload.register_routes', true)) {
            Route::middleware(config('bulk-upload.route_middleware', ['api']))
                ->prefix(config('bulk-upload.route_prefix', 'api'))
                ->group(__DIR__ . '/routes.php');
        }

        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__ . '/../config/bulk-upload.php' => config_path('bulk-upload.php'),
            ], 'bulk-upload-config');

            $this->publishes([
                __DIR__ . '/../database/migrations' => database_path('migrations'),
            ], 'bulk-upload-migrations');
        }
    }
}
