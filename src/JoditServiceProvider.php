<?php

namespace Nasirkhan\LaravelJodit;

use Filament\Support\Assets\AlpineComponent;
use Filament\Support\Facades\FilamentAsset;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;

class JoditServiceProvider extends ServiceProvider
{
    private const FILAMENT_ASSET_PACKAGE = 'nasirkhan/laravel-jodit';

    public function boot(): void
    {
        $this->loadTranslationsFrom(__DIR__.'/../resources/lang', 'jodit');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'jodit');

        Blade::componentNamespace('Nasirkhan\\LaravelJodit\\View\\Components', 'jodit');

        if (class_exists(FilamentAsset::class) && class_exists(AlpineComponent::class)) {
            FilamentAsset::register([
                AlpineComponent::make(
                    'jodit-editor',
                    __DIR__.'/../dist/jodit-editor.js',
                ),
            ], package: self::FILAMENT_ASSET_PACKAGE);
        }

        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/jodit.php' => config_path('jodit.php'),
            ], 'jodit-config');

            $this->publishes([
                __DIR__.'/../resources/views' => resource_path('views/vendor/jodit'),
            ], 'jodit-views');

            $this->publishes([
                __DIR__.'/../dist' => public_path('vendor/laravel-jodit'),
            ], 'jodit-assets');
        }

        if (config('jodit.route.enabled', true)) {
            $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
        }
    }

    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/jodit.php', 'jodit');
    }
}
