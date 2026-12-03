<?php

use ApiMedia\FilamentProfanity\Actions\RestoreProfanityRuleAction;
use ApiMedia\FilamentProfanity\ProfanityPlugin;
use ApiMedia\FilamentProfanity\Resources\Pages\CreateRule;
use ApiMedia\FilamentProfanity\Resources\Pages\ListRules;
use ApiMedia\FilamentProfanity\Resources\ProfanityRuleResource;
use ApiMedia\FilamentProfanity\Tests\Fixtures\AbstractRule;
use ApiMedia\FilamentProfanity\Tests\Fixtures\CustomRuleResource;
use ApiMedia\FilamentProfanity\Tests\Fixtures\KeepRulesPolicy;
use ApiMedia\FilamentProfanity\Tests\Fixtures\SiteRule;
use ApiMedia\FilamentProfanity\Tests\Fixtures\TrashableRule;
use ApiMedia\LaravelProfanity\Models\ProfanityRule;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Panel;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Auth\GenericUser;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;

it('registers a resource for the adapter model and explains a missing model', function (): void {
    $panel = Panel::make()->id('test')->plugin(ProfanityPlugin::make());
    expect($panel->getResources())->toContain(ProfanityRuleResource::class);

    Config::set('profanity.model', ProfanityRule::class);
    expect(ProfanityRuleResource::getModel())->toBe(ProfanityRule::class);

    Config::set('profanity.model', null);
    expect(ProfanityRuleResource::canAccess())->toBeFalse();
});

it('does not break model lookups of other resources without a valid model', function (?string $model): void {
    Config::set('profanity.model', $model);
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    expect(ProfanityRuleResource::getModel())->not->toBe(ProfanityRule::class)
        ->and(Filament::getModelResource(SiteRule::class))->toBeNull();
})->with([null, 'MissingRule', GenericUser::class, AbstractRule::class]);

it('configures navigation and labels per panel', function (): void {
    $panel = Panel::make()->id('moderation')
        ->plugin(ProfanityPlugin::make()
            ->navigationGroup('Модерация')
            ->navigationIcon('heroicon-o-shield-check')
            ->navigationSort(42)
            ->navigationLabel('Словарь')
            ->modelLabel('запись словаря')
            ->pluralModelLabel('записи словаря')
            ->slug('dictionary'));

    Filament::setCurrentPanel($panel);

    expect(ProfanityRuleResource::getNavigationGroup())->toBe('Модерация')
        ->and(ProfanityRuleResource::getNavigationIcon())->toBe('heroicon-o-shield-check')
        ->and(ProfanityRuleResource::getNavigationSort())->toBe(42)
        ->and(ProfanityRuleResource::getNavigationLabel())->toBe('Словарь')
        ->and(ProfanityRuleResource::getModelLabel())->toBe('запись словаря')
        ->and(ProfanityRuleResource::getPluralModelLabel())->toBe('записи словаря')
        ->and(ProfanityRuleResource::getSlug($panel))->toBe('dictionary');

    $other = Filament::getPanel('admin');
    Filament::setCurrentPanel($other);
    expect(ProfanityRuleResource::getNavigationGroup())->toBeNull()
        ->and(ProfanityRuleResource::getSlug($other))->toBe('profanity-rules');
});

it('assigns the callback author while leaving the author empty without a callback', function (): void {
    $this->actingAs(new GenericUser(['id' => 42]));

    Livewire::test(CreateRule::class)
        ->fillForm(['pattern' => 'лотос'])
        ->call('create')
        ->assertHasNoFormErrors();
    expect(ProfanityRule::sole()->created_by)->toBeNull();

    Filament::getCurrentPanel()->getPlugin('filament-profanity')
        ->authorUsing(fn () => auth()->id());

    Livewire::test(CreateRule::class)
        ->fillForm(['pattern' => 'слива'])
        ->call('create')
        ->assertHasNoFormErrors();

    $record = ProfanityRule::query()->where('pattern', 'слива')->sole();
    expect($record->created_by)->toBe(42);
    Livewire::test(ListRules::class)
        ->assertTableColumnStateSet('created_by', 42, $record);
});

it('extends the form and table with site metadata', function (): void {
    Config::set('profanity.model', SiteRule::class);

    Filament::getCurrentPanel()->getPlugin('filament-profanity')
        ->authorUsing(fn (): int => throw new LogicException('A schema without an author must skip the callback.'))
        ->modifyFormUsing(fn (Schema $schema) => $schema->components([
            ...$schema->getComponents(withHidden: true),
            Section::make('Модерация')->columnSpanFull()->schema([
                TextInput::make('category')->required(),
            ]),
        ]))
        ->modifyTableUsing(fn (Table $table) => $table->pushColumns([
            TextColumn::make('category'),
        ]));

    $form = Livewire::test(CreateRule::class)
        ->assertFormFieldExists('category')
        ->fillForm(['expression' => 'лотос', 'category' => 'растения'])
        ->call('create')
        ->assertHasNoFormErrors();

    $cards = $form->instance()->getSchema('form')->getComponents();
    expect(array_map(fn (Section $card) => $card->getHeading(), $cards))->toBe(['Правило', 'Модерация']);

    $rule = SiteRule::sole();
    Livewire::test(ListRules::class)
        ->assertTableColumnStateSet('category', 'растения', $rule);
});

it('uses a replacement resource and its inherited pages in just one panel', function (): void {
    Config::set('profanity.model', SiteRule::class);
    $panel = Filament::getPanel('custom');

    expect($panel->getResources())->toContain(CustomRuleResource::class)
        ->not->toContain(ProfanityRuleResource::class);

    $this->get('/custom/dictionary')->assertOk();
    $this->get('/custom/dictionary/create')->assertOk()->assertSee('Категория сайта');
    $this->get('/admin/profanity-rules/create')->assertOk()->assertDontSee('Категория сайта');

    Filament::setCurrentPanel($panel);
    Livewire::test(CreateRule::class)
        ->fillForm(['expression' => 'лотос', 'category' => 'растения'])
        ->call('create')
        ->assertHasNoFormErrors();

    $record = SiteRule::sole();
    expect($record->category)->toBe('растения');
    $this->get('/custom/dictionary/'.$record->getKey().'/edit')->assertOk()->assertSee('Правка правила сайта');
    $this->get('/admin/profanity-rules/'.$record->getKey().'/edit')->assertOk()->assertDontSee('Правка правила сайта');
});

it('keeps the dashboard available and denies rule URLs without a valid model', function (?string $model): void {
    Config::set('profanity.model', $model);

    $this->get('/admin')->assertOk()->assertDontSee('profanity-rules');
    expect(ProfanityRuleResource::canAccess())->toBeFalse()
        ->and(ProfanityRuleResource::shouldRegisterNavigation())->toBeFalse();

    foreach (['', '/create', '/1/edit'] as $path) {
        $this->get('/admin/profanity-rules'.$path)->assertForbidden();
    }
})->with([null, 'MissingRule', GenericUser::class, AbstractRule::class]);

it('protects the resource with a panel-specific condition in addition to the model policy', function (): void {
    $record = ProfanityRule::create(['pattern' => 'лотос', 'pattern_type' => 'exact']);
    $user = (new User)->forceFill(['id' => 42, 'name' => 'Admin']);
    $this->actingAs($user);
    $sectionAllowed = false;

    Filament::getPanel('admin')->getPlugin('filament-profanity')
        ->canAccessUsing(function () use (&$sectionAllowed): bool {
            return $sectionAllowed;
        });

    $this->get('/admin')->assertOk()->assertDontSee('profanity-rules');
    foreach (['', '/create', '/'.$record->getKey().'/edit'] as $path) {
        $this->get('/admin/profanity-rules'.$path)->assertForbidden();
    }
    $this->get('/custom/dictionary')->assertOk();

    $sectionAllowed = true;
    $this->get('/admin/profanity-rules')->assertOk();
    $page = Livewire::test(ListRules::class);
    $sectionAllowed = false;
    $page->call('$refresh')->assertForbidden();

    $sectionAllowed = true;
    Gate::policy(ProfanityRule::class, KeepRulesPolicy::class);
    Gate::before(fn (User $user, string $ability): ?bool => $ability === 'viewAny' ? false : null);
    $this->get('/admin/profanity-rules')->assertForbidden();
});

it('uses the same default slug for a replacement resource', function (): void {
    $panel = Panel::make()->id('test')->plugin(ProfanityPlugin::make()->resource(CustomRuleResource::class));

    expect(CustomRuleResource::getSlug($panel))->toBe('profanity-rules');
});

it('lets the site add a named restore action with conflict protection', function (): void {
    Config::set('profanity.model', TrashableRule::class);
    $record = TrashableRule::create(['expression' => 'лотос', 'kind' => 'exact']);
    $record->delete();
    $live = TrashableRule::create(['expression' => 'лотос', 'kind' => 'wildcard']);

    Filament::getPanel('admin')->getPlugin('filament-profanity')
        ->modifyTableUsing(fn (Table $table) => $table->pushRecordActions([RestoreProfanityRuleAction::make('siteRestore')]));

    Livewire::test(ListRules::class)
        ->filterTable('trashed', false)
        ->callAction(TestAction::make('siteRestore')->table($record))
        ->assertNotified('Активное правило с таким паттерном уже есть: #'.$live->getKey());

    expect($record->refresh()->trashed())->toBeTrue();
});
