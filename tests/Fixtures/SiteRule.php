<?php

namespace ApiMedia\FilamentProfanity\Tests\Fixtures;

use ApiMedia\LaravelProfanity\Concerns\HasProfanityRules;
use ApiMedia\LaravelProfanity\Contracts\ProfanityRuleModel;
use ApiMedia\LaravelProfanity\ProfanityRuleSchema;
use Illuminate\Database\Eloquent\Model;

class SiteRule extends Model implements ProfanityRuleModel
{
    use HasProfanityRules;

    protected $table = 'site_rules';

    protected $guarded = [];

    public static function profanityRuleSchema(): ProfanityRuleSchema
    {
        return new ProfanityRuleSchema(
            patternColumn: 'expression',
            patternTypeColumn: 'kind',
            effectColumn: null,
            activeColumn: null,
            uniqueByPattern: true,
            authorColumn: null,
            noteColumn: null,
        );
    }
}
