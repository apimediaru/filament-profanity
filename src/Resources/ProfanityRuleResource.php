<?php

namespace ApiMedia\FilamentProfanity\Resources;

use ApiMedia\FilamentProfanity\Actions\RestoreProfanityRuleAction;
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
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Panel;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;
use ReflectionClass;
use UnitEnum;

class ProfanityRuleResource extends Resource
{
    protected static ?string $slug = 'profanity-rules';

    /**
     * Returns a placeholder while profanity.model is missing or invalid; access is denied then.
     *
     * @return class-string<Model&ProfanityRuleModel>
     */
    public static function getModel(): string
    {
        try {
            return ProfanityFilter::ruleModel() ?? UnconfiguredRuleModel::class;
        } catch (InvalidArgumentException) {
            return UnconfiguredRuleModel::class;
        }
    }

    public static function canAccess(): bool
    {
        return self::hasRuleModel()
            && parent::canAccess()
            && (ProfanityPlugin::forPanel()?->accessCondition?->__invoke() ?? true);
    }

    public static function shouldRegisterNavigation(): bool
    {
        return self::hasRuleModel() && parent::shouldRegisterNavigation();
    }

    private static function hasRuleModel(): bool
    {
        try {
            $model = ProfanityFilter::ruleModel();

            return $model !== null && (new ReflectionClass($model))->isInstantiable();
        } catch (InvalidArgumentException) {
            return false;
        }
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

    public static function getNavigationLabel(): string
    {
        return ProfanityPlugin::forPanel()->navigationLabel ?? static::$navigationLabel ?? static::getTitleCasePluralModelLabel();
    }

    public static function getSlug(?Panel $panel = null): string
    {
        return ProfanityPlugin::forPanel($panel)->slug ?? parent::getSlug($panel);
    }

    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        $query = parent::getRecordRouteBindingEloquentQuery();

        return self::usesSoftDeletes() ? $query->withoutGlobalScope(SoftDeletingScope::class) : $query;
    }

    public static function routes(Panel $panel, ?\Closure $registerPageRoutes = null): void
    {
        // Filament asks for getPages() without passing the panel while building routes.
        $previous = Filament::getCurrentPanel();
        Filament::setCurrentPanel($panel);
        try {
            parent::routes($panel, $registerPageRoutes);
        } finally {
            Filament::setCurrentPanel($previous);
        }
    }

    public static function getPages(): array
    {
        $pages = static::getRulePageClasses();
        $debug = ProfanityPlugin::forPanel()?->debugPage;

        return [
            'index' => $pages['index']::route('/'),
            'create' => $pages['create']::route('/create'),
            'edit' => $pages['edit']::route('/{record}/edit'),
            ...($debug === null ? [] : ['debug' => $debug::route('/debug')]),
        ];
    }

    /** @return array{index: class-string<ListRules>, create: class-string<CreateRule>, edit: class-string<EditRule>} */
    protected static function getRulePageClasses(): array
    {
        return [
            'index' => ListRules::class,
            'create' => CreateRule::class,
            'edit' => EditRule::class,
        ];
    }

    public static function form(Schema $schema): Schema
    {
        $columns = static::getModel()::profanityRuleSchema();

        $pattern = TextInput::make($columns->patternColumn)
            ->label(__('filament-profanity::rules.pattern'))
            ->columnSpanFull()
            ->required()
            ->rule('string')
            ->rule(fn (?Model $record): ProfanityPattern => new ProfanityPattern(ignoreId: $record?->getKey()))
            ->dehydrateStateUsing(fn (?string $state): ?string => $state === null ? null : ProfanityRuleInspector::normalizePattern($state));

        if (self::usesSoftDeletes()) {
            $pattern->belowErrorMessage([self::restoreHint($pattern)]);
        }

        $fields = [
            $pattern,
            Select::make($columns->patternTypeColumn)
                ->label(__('filament-profanity::rules.pattern_type'))
                ->options(self::typeOptions())
                ->default(ProfanityPatternType::Exact->value)
                ->required(),
        ];

        if ($columns->effectColumn !== null) {
            $fields[] = Select::make($columns->effectColumn)
                ->label(__('filament-profanity::rules.effect'))
                ->options(self::effectOptions())
                ->default(ProfanityRuleEffect::Block->value)
                ->required();
        }

        if ($columns->activeColumn !== null) {
            $fields[] = Toggle::make($columns->activeColumn)
                ->label(__('filament-profanity::rules.active'))
                ->columnSpanFull()
                ->default(true);
        }

        if ($columns->noteColumn !== null) {
            $fields[] = Textarea::make($columns->noteColumn)
                ->label(__('filament-profanity::rules.note'))
                ->columnSpanFull();
        }

        $schema->components([
            Section::make(__('filament-profanity::rules.rule_section'))
                ->columnSpanFull()
                ->columns($columns->effectColumn === null ? 1 : 2)
                ->schema($fields),
        ]);
        $modifyForm = ProfanityPlugin::forPanel()?->formModifier;
        $modifyForm?->__invoke($schema);

        return $schema;
    }

    public static function table(Table $table): Table
    {
        $model = static::getModel();
        $schema = $model::profanityRuleSchema();
        $typeLabel = __('filament-profanity::rules.pattern_type');
        $types = self::typeOptions();

        $columns = [];
        $filters = [
            SelectFilter::make($schema->patternTypeColumn)->label($typeLabel)->options($types),
        ];

        if ($schema->effectColumn !== null) {
            $label = __('filament-profanity::rules.effect');
            $effects = self::effectOptions();
            $columns[] = self::optionColumn($schema->effectColumn, $label, $effects);
            $filters[] = SelectFilter::make($schema->effectColumn)->label($label)->options($effects);
        }

        $columns[] = TextColumn::make($schema->patternColumn)
            ->label(__('filament-profanity::rules.pattern'))
            ->searchable()
            ->sortable();
        $columns[] = self::optionColumn($schema->patternTypeColumn, $typeLabel, $types)->sortable();

        if ($schema->activeColumn !== null) {
            $label = __('filament-profanity::rules.active');
            $columns[] = IconColumn::make($schema->activeColumn)->label($label)->boolean()->sortable();
            $filters[] = TernaryFilter::make($schema->activeColumn)->label($label);
        }

        if ($schema->authorColumn !== null) {
            $columns[] = TextColumn::make($schema->authorColumn)->label(__('filament-profanity::rules.author'))->sortable();
        }

        $instance = new $model;
        if ($instance->usesTimestamps() && ($createdAt = $instance->getCreatedAtColumn()) !== null) {
            $columns[] = TextColumn::make($createdAt)->label(__('filament-profanity::rules.created_at'))->dateTime()->sortable();
            $table->defaultSort($createdAt, 'desc');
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
                ->successNotificationTitle(__('filament-profanity::rules.activity_updated'))
                ->action(function (Action $action, Model $record) use ($active): void {
                    $record->setAttribute($active, ! $record->getAttribute($active));

                    if ($record->save()) {
                        $action->success();
                    }
                });
        }

        $actions[] = DeleteAction::make();
        $bulkActions = [DeleteBulkAction::make()->authorizeIndividualRecords()];

        if (self::usesSoftDeletes()) {
            $filters[] = TrashedFilter::make();
            $actions[] = RestoreProfanityRuleAction::make();
            $actions[] = ForceDeleteAction::make();
            $bulkActions[] = RestoreProfanityRuleAction::bulk();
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

    private static function restoreHint(TextInput $pattern): RestoreAction
    {
        $previousInput = null;
        $target = null;
        $match = function () use ($pattern, &$previousInput, &$target): ?Model {
            if (! $pattern->getLivewire()->getErrorBag()->has($pattern->getStatePath())) {
                return null;
            }

            $rawState = $pattern->getContainer()->getRawState();
            $state = $rawState instanceof Arrayable ? $rawState->toArray() : $rawState;
            $record = $pattern->getRecord();
            $ignoreId = $record instanceof Model ? $record->getKey() : null;
            $input = [$state, $ignoreId];

            // Filament shares this field instance across evaluations in the same round trip.
            if ($input !== $previousInput) {
                $target = self::trashedRuleMatching($pattern->getName(), $state, $ignoreId);
                $previousInput = $input;
            }

            return $target;
        };

        return RestoreProfanityRuleAction::make('restoreTrashedRule')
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

    /** @param array<mixed> $state */
    private static function trashedRuleMatching(string $field, array $state, int|string|null $ignoreId): ?Model
    {
        $rule = new ProfanityPattern(ignoreId: $ignoreId);
        Validator::make(['fields' => $state], ['fields.'.$field => [$rule]])->fails();

        if (($id = $rule->trashedRuleId()) === null) {
            return null;
        }

        // Keep site scopes when resolving a rule offered by the adapter.
        $target = static::getEloquentQuery()->withoutGlobalScope(SoftDeletingScope::class)->find($id);

        return $target && method_exists($target, 'trashed') && $target->trashed() ? $target : null;
    }

    private static function usesSoftDeletes(): bool
    {
        return in_array(SoftDeletes::class, class_uses_recursive(static::getModel()), true);
    }

    /** @param array<string, string> $options */
    private static function optionColumn(string $column, string $label, array $options): TextColumn
    {
        return TextColumn::make($column)
            ->label($label)
            ->state(fn (Model $record): mixed => $record->getRawOriginal($column))
            ->formatStateUsing(fn (string $state): string => $options[$state] ?? $state);
    }

    /** @return array<string, string> */
    private static function effectOptions(): array
    {
        $options = [];
        foreach (ProfanityRuleEffect::cases() as $effect) {
            $options[$effect->value] = $effect->label();
        }

        return $options;
    }

    /** @return array<string, string> */
    private static function typeOptions(): array
    {
        $options = [];
        foreach (ProfanityPatternType::cases() as $type) {
            $options[$type->value] = __('filament-profanity::rules.types.'.$type->value);
        }

        return $options;
    }
}
