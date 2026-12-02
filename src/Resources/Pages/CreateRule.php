<?php

namespace ApiMedia\FilamentProfanity\Resources\Pages;

use ApiMedia\FilamentProfanity\ProfanityPlugin;
use Filament\Resources\Pages\CreateRecord;

class CreateRule extends CreateRecord
{
    use UsesProfanityResource;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data = parent::mutateFormDataBeforeCreate($data);
        $column = static::getResource()::getModel()::profanityRuleSchema()->authorColumn;

        if ($column === null) {
            return $data;
        }

        $resolveAuthor = ProfanityPlugin::forPanel()?->authorResolver;
        unset($data[$column]);

        if ($resolveAuthor !== null) {
            $data[$column] = $resolveAuthor();
        }

        return $data;
    }
}
