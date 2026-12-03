<?php

namespace ApiMedia\FilamentProfanity;

use ApiMedia\FilamentProfanity\Resources\Pages\DebugRules;
use ApiMedia\FilamentProfanity\Resources\ProfanityRuleResource;
use BackedEnum;
use Closure;
use Filament\Contracts\Plugin;
use Filament\Facades\Filament;
use Filament\Panel;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use UnitEnum;

final class ProfanityPlugin implements Plugin
{
    /** @var class-string<DebugRules>|null */
    public private(set) ?string $debugPage = null;

    public private(set) int $debugMaxLength = 2000;

    private const ID = 'filament-profanity';

    /**
     * @internal
     *
     * @var class-string<ProfanityRuleResource>
     */
    public private(set) string $resourceClass = ProfanityRuleResource::class;

    /** @internal */
    public private(set) string|UnitEnum|null $navigationGroup = null;

    /** @internal */
    public private(set) string|BackedEnum|null $navigationIcon = null;

    /** @internal */
    public private(set) ?int $navigationSort = null;

    /** @internal */
    public private(set) ?string $navigationLabel = null;

    /** @internal */
    public private(set) ?string $modelLabel = null;

    /** @internal */
    public private(set) ?string $pluralModelLabel = null;

    /** @internal */
    public private(set) ?string $slug = null;

    /**
     * @internal
     *
     * @var (Closure(): (int|string|null))|null
     */
    public private(set) ?Closure $authorResolver = null;

    /**
     * @internal
     *
     * @var (Closure(Schema): mixed)|null
     */
    public private(set) ?Closure $formModifier = null;

    /**
     * @internal
     *
     * @var (Closure(Table): mixed)|null
     */
    public private(set) ?Closure $tableModifier = null;

    /**
     * @internal
     *
     * @var (Closure(): bool)|null
     */
    public private(set) ?Closure $accessCondition = null;

    /** @internal */
    public static function forPanel(?Panel $panel = null): ?self
    {
        $panel ??= Filament::getCurrentOrDefaultPanel();
        $plugin = $panel?->getPlugins()[self::ID] ?? null;

        return $plugin instanceof self ? $plugin : null;
    }

    public static function make(): static
    {
        return app(self::class);
    }

    public function getId(): string
    {
        return self::ID;
    }

    public function register(Panel $panel): void
    {
        $panel->resources([$this->resourceClass]);
        if ($this->debugPage !== null) {
            $panel->livewireComponents([$this->debugPage]);
        }
    }

    public function boot(Panel $panel): void {}

    /** @param class-string<ProfanityRuleResource> $resource */
    public function resource(string $resource): self
    {
        $this->resourceClass = $resource;

        return $this;
    }

    /** @param class-string $page */
    public function debugger(string $page = DebugRules::class, int $maxLength = 2000): self
    {
        if (! is_a($page, DebugRules::class, true) || $maxLength < 1) {
            throw new \InvalidArgumentException('Expected a DebugRules page class and a positive text limit.');
        }
        $this->debugPage = $page;
        $this->debugMaxLength = $maxLength;

        return $this;
    }

    public function navigationGroup(string|UnitEnum|null $navigationGroup): self
    {
        $this->navigationGroup = $navigationGroup;

        return $this;
    }

    public function navigationIcon(string|BackedEnum|null $navigationIcon): self
    {
        $this->navigationIcon = $navigationIcon;

        return $this;
    }

    public function navigationSort(?int $navigationSort): self
    {
        $this->navigationSort = $navigationSort;

        return $this;
    }

    public function navigationLabel(?string $navigationLabel): self
    {
        $this->navigationLabel = $navigationLabel;

        return $this;
    }

    public function modelLabel(?string $modelLabel): self
    {
        $this->modelLabel = $modelLabel;

        return $this;
    }

    public function pluralModelLabel(?string $pluralModelLabel): self
    {
        $this->pluralModelLabel = $pluralModelLabel;

        return $this;
    }

    public function slug(?string $slug): self
    {
        $this->slug = $slug;

        return $this;
    }

    /** @param Closure(): bool $callback */
    public function canAccessUsing(Closure $callback): self
    {
        $this->accessCondition = $callback;

        return $this;
    }

    /** @param Closure(): (int|string|null) $callback */
    public function authorUsing(Closure $callback): self
    {
        $this->authorResolver = $callback;

        return $this;
    }

    /** @param Closure(Schema): mixed $callback */
    public function modifyFormUsing(Closure $callback): self
    {
        $this->formModifier = $callback;

        return $this;
    }

    /** @param Closure(Table): mixed $callback */
    public function modifyTableUsing(Closure $callback): self
    {
        $this->tableModifier = $callback;

        return $this;
    }
}
