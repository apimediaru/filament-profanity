<?php

namespace ApiMedia\FilamentProfanity\Tests\Fixtures;

use ApiMedia\FilamentProfanity\Resources\Pages\EditRule;

class CustomEditRule extends EditRule
{
    public function getTitle(): string
    {
        return 'Правка правила сайта';
    }
}
