<?php

namespace ApiMedia\FilamentProfanity\Resources;

use ApiMedia\LaravelProfanity\Contracts\ProfanityRuleModel;
use Illuminate\Database\Eloquent\Model;

/**
 * Placeholder returned by the resource while profanity.model is missing or invalid.
 * The resource denies access in that state; the placeholder only keeps Filament's
 * model-to-resource lookups for other resources working.
 *
 * @internal
 */
abstract class UnconfiguredRuleModel extends Model implements ProfanityRuleModel {}
