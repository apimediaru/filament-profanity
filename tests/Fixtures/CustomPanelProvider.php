<?php

namespace ApiMedia\FilamentProfanity\Tests\Fixtures;

use ApiMedia\FilamentProfanity\ProfanityPlugin;
use Filament\Panel;
use Filament\PanelProvider;

class CustomPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('custom')
            ->path('custom')
            ->middleware(['web'])
            ->plugin(ProfanityPlugin::make()
                ->resource(CustomRuleResource::class)
                ->debugger(CustomDebugRules::class, maxLength: 80)
                ->slug('dictionary'));
    }
}
