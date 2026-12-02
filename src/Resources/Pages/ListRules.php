<?php

namespace ApiMedia\FilamentProfanity\Resources\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListRules extends ListRecords
{
    use UsesProfanityResource;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
