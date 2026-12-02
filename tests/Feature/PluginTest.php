<?php

use ApiMedia\FilamentProfanity\ProfanityPlugin;
use ApiMedia\FilamentProfanity\Resources\Pages\CreateRule;
use ApiMedia\FilamentProfanity\Resources\Pages\ListRules;
use ApiMedia\FilamentProfanity\Resources\ProfanityRuleResource;
use ApiMedia\FilamentProfanity\Tests\Fixtures\CustomRuleResource;
use ApiMedia\FilamentProfanity\Tests\Fixtures\SiteRule;
use ApiMedia\LaravelProfanity\Models\ProfanityRule;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Panel;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Auth\GenericUser;
use Illuminate\Support\Facades\Config;
use Livewire\Livewire;

it('registers a resource for the adapter model and explains a missing model', function (): void {
    $panel = Panel::make()->id('test')->plugin(ProfanityPlugin::make());
    expect($panel->getResources())->toContain(ProfanityRuleResource::class);

    Config::set('profanity.model', ProfanityRule::class);
    expect(ProfanityRuleResource::getModel())->toBe(ProfanityRule::class);

    Config::set('profanity.model', null);
    expect(fn () => ProfanityRuleResource::getModel())->toThrow(LogicException::class, 'profanity.model');
});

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
            ...$schema->getComponents(),
            TextInput::make('category')->required(),
        ]))
        ->modifyTableUsing(fn (Table $table) => $table->pushColumns([
            TextColumn::make('category'),
        ]));

    Livewire::test(CreateRule::class)
        ->assertFormFieldExists('category')
        ->fillForm(['expression' => 'лотос', 'category' => 'растения'])
        ->call('create')
        ->assertHasNoFormErrors();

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
    $this->get('/custom/dictionary/'.$record->getKey().'/edit')->assertOk()->assertSee('Категория сайта');
});
