<?php

namespace ApiMedia\FilamentProfanity\Resources\Pages;

use ApiMedia\FilamentProfanity\Actions\RestoreProfanityRuleAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditRule extends EditRecord
{
    use UsesProfanityResource;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()->successRedirectUrl(fn (): string => static::getResource()::getUrl()),
            RestoreProfanityRuleAction::make(),
            ForceDeleteAction::make()->successRedirectUrl(fn (): string => static::getResource()::getUrl()),
        ];
    }
}
