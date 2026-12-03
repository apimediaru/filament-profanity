<?php

namespace ApiMedia\FilamentProfanity\Resources\Pages;

use ApiMedia\FilamentProfanity\ProfanityPlugin;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListRules extends ListRecords
{
    use UsesProfanityResource;

    protected function getHeaderActions(): array
    {
        $actions = [CreateAction::make()];
        if (ProfanityPlugin::forPanel()?->debugPage !== null) {
            $actions[] = Action::make('debug')
                ->label(__('filament-profanity::debug.title'))
                ->url(static::getResource()::getUrl('debug'));
        }

        return $actions;
    }
}
