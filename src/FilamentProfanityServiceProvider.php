<?php

namespace ApiMedia\FilamentProfanity;

use Illuminate\Support\ServiceProvider;

final class FilamentProfanityServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $path = __DIR__.'/../lang';

        $this->loadViewsFrom(__DIR__.'/../resources/views', 'filament-profanity');
        $this->loadTranslationsFrom($path, 'filament-profanity');

        $this->publishes([
            $path => lang_path('vendor/filament-profanity'),
        ], 'filament-profanity-translations');
    }
}
