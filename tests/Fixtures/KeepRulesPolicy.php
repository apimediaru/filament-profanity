<?php

namespace ApiMedia\FilamentProfanity\Tests\Fixtures;

use ApiMedia\LaravelProfanity\Models\ProfanityRule;
use Illuminate\Contracts\Auth\Authenticatable;

class KeepRulesPolicy
{
    public function delete(Authenticatable $user, ProfanityRule $record): bool
    {
        return false;
    }

    public function deleteAny(Authenticatable $user): bool
    {
        return false;
    }

    public function restore(Authenticatable $user, ProfanityRule $record): bool
    {
        return false;
    }

    public function update(Authenticatable $user, ProfanityRule $record): bool
    {
        return false;
    }
}
