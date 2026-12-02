<?php

namespace ApiMedia\FilamentProfanity\Tests\Fixtures;

use ApiMedia\FilamentProfanity\ProfanityPlugin;
use Filament\Panel;
use Filament\PanelProvider;

class TestPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->middleware(['web'])
            ->plugin(ProfanityPlugin::make());
    }
}
