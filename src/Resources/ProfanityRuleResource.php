<?php

namespace ApiMedia\FilamentProfanity\Resources;

use ApiMedia\FilamentProfanity\Actions\RestoreRule;
use ApiMedia\FilamentProfanity\ProfanityPlugin;
use ApiMedia\FilamentProfanity\Resources\Pages\CreateRule;
use ApiMedia\FilamentProfanity\Resources\Pages\EditRule;
use ApiMedia\FilamentProfanity\Resources\Pages\ListRules;
use ApiMedia\LaravelProfanity\Contracts\ProfanityRuleModel;
use ApiMedia\LaravelProfanity\Enums\ProfanityRuleEffect;
use ApiMedia\LaravelProfanity\ProfanityFilter;
use ApiMedia\LaravelProfanity\ProfanityRuleInspector;
use ApiMedia\LaravelProfanity\Rules\ProfanityPattern;
use ApiMedia\Profanity\ProfanityPatternType;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Panel;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Facades\Validator;
use LogicException;
use UnitEnum;

/** @extends resource<Model&ProfanityRuleModel> */
class ProfanityRuleResource extends Resource
{
    /** @return class-string<Model&ProfanityRuleModel> */
    public static function getModel(): string
    {
        return ProfanityFilter::ruleModel()
            ?? throw new LogicException('Set profanity.model to an Eloquent model implementing ProfanityRuleModel before using the Filament profanity resource.');
    }

    public static function getModelLabel(): string
    {
        return ProfanityPlugin::forPanel()->modelLabel ?? static::$modelLabel ?? __('filament-profanity::rules.model');
    }

    public static function getPluralModelLabel(): string
    {
        return ProfanityPlugin::forPanel()->pluralModelLabel ?? static::$pluralModelLabel ?? __('filament-profanity::rules.plural_model');
    }

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return ProfanityPlugin::forPanel()->navigationGroup ?? parent::getNavigationGroup();
    }

    public static function getNavigationIcon(): string|BackedEnum|Htmlable|null
    {
        return ProfanityPlugin::forPanel()->navigationIcon ?? parent::getNavigationIcon();
    }

    public static function getNavigationSort(): ?int
    {
        return ProfanityPlugin::forPanel()->navigationSort ?? parent::getNavigationSort();
    }

    public static function getNavigationLabel(): string|Htmlable
    {
        return ProfanityPlugin::forPanel()->navigationLabel ?? parent::getNavigationLabel();
    }

    public static function getSlug(?Panel $panel = null): string
    {
        return ProfanityPlugin::forPanel($panel)->slug ?? parent::getSlug($panel);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListRules::route('/'),
            'create' => CreateRule::route('/create'),
            'edit' => EditRule::route('/{record}/edit'),
        ];
    }

    public static function form(Schema $schema): Schema
    {
        $columns = static::getModel()::profanityRuleSchema();
        $fields = [];

        if ($columns->effectColumn !== null) {
            $fields[] = Select::make($columns->effectColumn)
                ->label(__('filament-profanity::rules.effect'))
                ->options(static::effectOptions())
                ->default(ProfanityRuleEffect::Block->value)
                ->required();
        }

        $pattern = TextInput::make($columns->patternColumn)
            ->label(__('filament-profanity::rules.pattern'))
            ->required()
            ->rule('string')
            ->rule(fn (?Model $record): ProfanityPattern => new ProfanityPattern(ignoreId: $record?->getKey()))
            ->dehydrateStateUsing(fn (?string $state): ?string => $state === null ? null : ProfanityRuleInspector::normalizePattern($state));

        if (static::usesSoftDeletes()) {
            $pattern->belowErrorMessage([static::restoreHint($pattern)]);
        }

        $fields[] = $pattern;
        $fields[] = Select::make($columns->patternTypeColumn)
            ->label(__('filament-profanity::rules.pattern_type'))
            ->options(static::typeOptions())
            ->default(ProfanityPatternType::Exact->value)
            ->required();

        if ($columns->activeColumn !== null) {
            $fields[] = Toggle::make($columns->activeColumn)
                ->label(__('filament-profanity::rules.active'))
                ->default(true);
        }

        if ($columns->noteColumn !== null) {
            $fields[] = Textarea::make($columns->noteColumn)
                ->label(__('filament-profanity::rules.note'));
        }

        $schema->components($fields);
        $modifyForm = ProfanityPlugin::forPanel()?->formModifier;
        $modifyForm?->__invoke($schema);

        return $schema;
    }

    public static function table(Table $table): Table
    {
        $model = static::getModel();
        $schema = $model::profanityRuleSchema();
        $typeLabel = __('filament-profanity::rules.pattern_type');
        $types = static::typeOptions();

        $columns = [];
        $filters = [
            SelectFilter::make($schema->patternTypeColumn)->label($typeLabel)->options($types),
        ];

        if ($schema->effectColumn !== null) {
            $label = __('filament-profanity::rules.effect');
            $effects = static::effectOptions();
            $columns[] = static::optionColumn($schema->effectColumn, $label, $effects);
            $filters[] = SelectFilter::make($schema->effectColumn)->label($label)->options($effects);
        }

        $columns[] = TextColumn::make($schema->patternColumn)
            ->label(__('filament-profanity::rules.pattern'))
            ->searchable();
        $columns[] = static::optionColumn($schema->patternTypeColumn, $typeLabel, $types);

        if ($schema->activeColumn !== null) {
            $label = __('filament-profanity::rules.active');
            $columns[] = IconColumn::make($schema->activeColumn)->label($label)->boolean();
            $filters[] = TernaryFilter::make($schema->activeColumn)->label($label);
        }

        if ($schema->authorColumn !== null) {
            $columns[] = TextColumn::make($schema->authorColumn)->label(__('filament-profanity::rules.author'));
        }

        $instance = new $model;
        if ($instance->usesTimestamps() && ($createdAt = $instance->getCreatedAtColumn()) !== null) {
            $columns[] = TextColumn::make($createdAt)->label(__('filament-profanity::rules.created_at'))->dateTime()->sortable();
        }

        $columns[] = TextColumn::make('profanity_validation')
            ->label(__('filament-profanity::rules.validation'))
            ->state(fn (Model&ProfanityRuleModel $record): ?string => ProfanityRuleInspector::inspect($record)['reason'])
            ->formatStateUsing(fn (): string => __('filament-profanity::rules.invalid'))
            ->tooltip(fn (string $state): string => $state)
            ->badge()
            ->color('danger');

        $actions = [EditAction::make()];
        if ($schema->activeColumn !== null) {
            $active = $schema->activeColumn;
            $actions[] = Action::make('toggleActive')
                ->label(fn (Model $record): string => $record->getAttribute($active)
                    ? __('filament-profanity::rules.deactivate')
                    : __('filament-profanity::rules.activate'))
                ->authorize(fn (Model $record): bool => static::canEdit($record))
                ->hidden(fn (Model $record): bool => method_exists($record, 'trashed') && $record->trashed())
                ->action(fn (Model $record): bool => $record->setAttribute($active, ! $record->getAttribute($active))->save());
        }

        $actions[] = DeleteAction::make();
        $bulkActions = [DeleteBulkAction::make()->authorizeIndividualRecords()];

        if (static::usesSoftDeletes()) {
            $filters[] = TrashedFilter::make();
            $actions[] = RestoreRule::single();
            $actions[] = ForceDeleteAction::make();
            $bulkActions[] = RestoreRule::bulk();
            $bulkActions[] = ForceDeleteBulkAction::make()->authorizeIndividualRecords();
        }

        $table
            ->columns($columns)
            ->filters($filters)
            ->recordActions($actions)
            ->toolbarActions([BulkActionGroup::make($bulkActions)]);

        $modifyTable = ProfanityPlugin::forPanel()?->tableModifier;
        $modifyTable?->__invoke($table);

        return $table;
    }

    protected static function restoreHint(TextInput $pattern): RestoreAction
    {
        $match = fn (): ?Model => self::trashedRuleMatching($pattern);

        return RestoreRule::single('restoreTrashedRule')
            ->modal(false)
            ->label(__('filament-profanity::rules.restore_trashed'))
            ->record($match)
            ->visible(fn (): bool => $match() !== null)
            ->authorize(fn (): bool => ($target = $match()) !== null && static::canRestore($target))
            ->using(function (Model $record) use ($pattern, $match): bool {
                if (! $record->is($match()) || ! method_exists($record, 'restore') || ! $record->restore()) {
                    return false;
                }

                $pattern->getLivewire()->resetValidation($pattern->getStatePath());

                return true;
            });
    }

    private static function trashedRuleMatching(TextInput $pattern): ?Model
    {
        if (! $pattern->getLivewire()->getErrorBag()->has($pattern->getStatePath())) {
            return null;
        }

        $state = $pattern->getContainer()->getRawState();
        $record = $pattern->getRecord();
        $rule = new ProfanityPattern(ignoreId: $record instanceof Model ? $record->getKey() : null);
        Validator::make(
            ['fields' => $state instanceof Arrayable ? $state->toArray() : $state],
            ['fields.'.$pattern->getName() => [$rule]],
        )->fails();

        if (($id = $rule->trashedRuleId()) === null) {
            return null;
        }

        // Keep site scopes when resolving a rule offered by the adapter.
        $target = static::getEloquentQuery()->withoutGlobalScope(SoftDeletingScope::class)->find($id);

        return $target && method_exists($target, 'trashed') && $target->trashed() ? $target : null;
    }

    protected static function usesSoftDeletes(): bool
    {
        return in_array(SoftDeletes::class, class_uses_recursive(static::getModel()), true);
    }

    /** @param array<string, string> $options */
    protected static function optionColumn(string $column, string $label, array $options): TextColumn
    {
        return TextColumn::make($column)
            ->label($label)
            ->state(fn (Model $record): mixed => $record->getRawOriginal($column))
            ->formatStateUsing(fn (string $state): string => $options[$state] ?? $state);
    }

    /** @return array<string, string> */
    protected static function effectOptions(): array
    {
        $options = [];
        foreach (ProfanityRuleEffect::cases() as $effect) {
            $options[$effect->value] = $effect->label();
        }

        return $options;
    }

    /** @return array<string, string> */
    protected static function typeOptions(): array
    {
        $options = [];
        foreach (ProfanityPatternType::cases() as $type) {
            $options[$type->value] = __('filament-profanity::rules.types.'.$type->value);
        }

        return $options;
    }
}
