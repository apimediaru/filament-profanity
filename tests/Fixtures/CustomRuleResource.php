<?php

namespace ApiMedia\FilamentProfanity\Tests\Fixtures;

use ApiMedia\FilamentProfanity\Resources\ProfanityRuleResource;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class CustomRuleResource extends ProfanityRuleResource
{
    protected static function getRulePageClasses(): array
    {
        return [...parent::getRulePageClasses(), 'edit' => CustomEditRule::class];
    }

    public static function form(Schema $schema): Schema
    {
        parent::form($schema);

        return $schema->components([
            ...$schema->getComponents(),
            TextInput::make('category')->label('Категория сайта'),
        ]);
    }
}
