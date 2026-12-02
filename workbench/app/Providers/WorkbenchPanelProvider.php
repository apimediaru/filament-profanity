<?php

namespace Workbench\App\Providers;

use ApiMedia\FilamentProfanity\ProfanityPlugin;
use ApiMedia\LaravelProfanity\Models\ProfanityRule;
use Filament\Panel;
use Filament\PanelProvider;

final class WorkbenchPanelProvider extends PanelProvider
{
    public function register(): void
    {
        $this->app['config']->set('profanity.model', ProfanityRule::class);

        parent::register();
    }

    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('workbench')
            ->path('admin')
            ->brandName('Filament Profanity')
            ->middleware(['web'])
            ->plugin(ProfanityPlugin::make());
    }
}
