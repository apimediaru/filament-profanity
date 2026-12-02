<?php

namespace ApiMedia\FilamentProfanity\Resources\Pages;

use ApiMedia\FilamentProfanity\ProfanityPlugin;
use ApiMedia\FilamentProfanity\Resources\ProfanityRuleResource;
use Filament\Panel;

/** @internal */
trait UsesProfanityResource
{
    public function bootUsesProfanityResource(): void
    {
        // Livewire calls mount() before Filament's resource authorization hook.
        static::authorizeResourceAccess();
    }

    /** @return class-string<ProfanityRuleResource> */
    public static function getResource(): string
    {
        return self::resourceForPanel();
    }

    /** @return class-string<ProfanityRuleResource> */
    private static function resourceForPanel(?Panel $panel = null): string
    {
        if (isset(static::$resource) && is_a(static::$resource, ProfanityRuleResource::class, true)) {
            return static::$resource;
        }

        return ProfanityPlugin::forPanel($panel)->resourceClass ?? ProfanityRuleResource::class;
    }

    public static function isEmailVerificationRequired(Panel $panel): bool
    {
        return self::resourceForPanel($panel)::isEmailVerificationRequired($panel);
    }

    public static function getEmailVerifiedMiddleware(Panel $panel): string
    {
        return self::resourceForPanel($panel)::getEmailVerifiedMiddleware($panel);
    }

    public static function isTenantSubscriptionRequired(Panel $panel): bool
    {
        return self::resourceForPanel($panel)::isTenantSubscriptionRequired($panel);
    }

    public static function getTenantSubscribedMiddleware(Panel $panel): string
    {
        return self::resourceForPanel($panel)::getTenantSubscribedMiddleware($panel);
    }
}
