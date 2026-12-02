<?php

namespace ApiMedia\FilamentProfanity\Tests\Fixtures;

use Illuminate\Database\Eloquent\SoftDeletes;

class TrashableRule extends SiteRule
{
    use SoftDeletes;
}
