<?php

use ApiMedia\FilamentProfanity\Resources\Pages\CreateRule;
use ApiMedia\FilamentProfanity\Resources\Pages\EditRule;
use ApiMedia\FilamentProfanity\Resources\Pages\ListRules;
use ApiMedia\FilamentProfanity\Resources\ProfanityRuleResource;
use ApiMedia\LaravelProfanity\Models\ProfanityRule;
use ApiMedia\Profanity\Contracts\ProfanityContract;
use Filament\Actions\Testing\TestAction;
use Filament\Forms\Components\Select;
use Livewire\Livewire;

it('opens the list and both rule forms in the panel', function (): void {
    $record = ProfanityRule::create(['pattern' => 'лотос', 'pattern_type' => 'exact']);

    $this->get(ProfanityRuleResource::getUrl())->assertOk()->assertSee('лотос');
    $this->get(ProfanityRuleResource::getUrl('create'))->assertOk();
    $this->get(ProfanityRuleResource::getUrl('edit', ['record' => $record]))->assertOk();

    Livewire::test(CreateRule::class)
        ->assertFormFieldExists('effect')
        ->assertFormFieldExists('pattern')
        ->assertFormFieldExists('pattern_type')
        ->assertFormFieldExists('is_active')
        ->assertFormFieldExists('note');

    Livewire::test(EditRule::class, ['record' => $record->getKey()])
        ->assertFormSet(['pattern' => 'лотос']);
});

it('creates and normalizes a blocking rule used by the next filter scope', function (): void {
    expect(app(ProfanityContract::class)->filter('лотос.'))->toBe('лотос.');

    Livewire::test(CreateRule::class)
        ->fillForm(['pattern' => ' лотос '])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(ProfanityRule::sole()->pattern)->toBe('лотос');
    app()->forgetScopedInstances();
    expect(app(ProfanityContract::class)->filter('лотос.'))->toBe('*****.');
});

it('rejects an invalid regular expression', function (): void {
    Livewire::test(CreateRule::class)
        ->fillForm(['pattern' => '[', 'pattern_type' => 'regex'])
        ->call('create')
        ->assertHasFormErrors(['pattern'])
        ->assertSee('Недопустимый паттерн');
});

it('rejects a live duplicate after normalization', function (): void {
    ProfanityRule::create(['pattern' => 'лотос', 'pattern_type' => 'exact']);

    Livewire::test(CreateRule::class)
        ->fillForm(['pattern' => ' лотос '])
        ->call('create')
        ->assertHasFormErrors(['pattern'])
        ->assertSee(__('profanity::validation.duplicate'));
});

it('saves an edit without treating the unchanged pattern as a duplicate', function (): void {
    $record = ProfanityRule::create(['pattern' => 'лотос', 'pattern_type' => 'exact']);

    Livewire::test(EditRule::class, ['record' => $record->getKey()])
        ->fillForm(['note' => 'Проверено'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($record->refresh()->note)->toBe('Проверено');
});

it('allows a word matched by the built-in dictionary in the next scope', function (): void {
    expect(app(ProfanityContract::class)->filter('хуй.'))->toBe('***.');

    Livewire::test(CreateRule::class)
        ->fillForm(['pattern' => 'хуй', 'effect' => 'allow'])
        ->call('create')
        ->assertHasNoFormErrors();

    app()->forgetScopedInstances();
    expect(app(ProfanityContract::class)->filter('хуй.'))->toBe('хуй.');
});

it('deactivates and reactivates a rule from the list', function (): void {
    $record = ProfanityRule::create(['pattern' => 'лотос', 'pattern_type' => 'exact']);
    expect(app(ProfanityContract::class)->filter('лотос.'))->toBe('*****.');

    Livewire::test(ListRules::class)
        ->callAction(TestAction::make('toggleActive')->table($record))
        ->assertNotified('Активность правила изменена');

    expect($record->refresh()->is_active)->toBeFalse();
    app()->forgetScopedInstances();
    expect(app(ProfanityContract::class)->filter('лотос.'))->toBe('лотос.');

    Livewire::test(ListRules::class)
        ->callAction(TestAction::make('toggleActive')->table($record))
        ->assertNotified('Активность правила изменена');
    expect($record->refresh()->is_active)->toBeTrue();
});

it('sorts rules by newest first and lets the user sort key columns', function (): void {
    $old = ProfanityRule::create([
        'pattern' => 'лотос', 'pattern_type' => 'exact', 'is_active' => true, 'created_by' => 10, 'created_at' => '2025-01-01',
    ]);
    $new = ProfanityRule::create([
        'pattern' => 'аист', 'pattern_type' => 'wildcard', 'is_active' => false, 'created_by' => 5, 'created_at' => '2025-02-01',
    ]);
    $list = Livewire::test(ListRules::class)->assertCanSeeTableRecords([$new, $old], inOrder: true);

    foreach (['pattern' => [$new, $old], 'pattern_type' => [$old, $new], 'is_active' => [$new, $old], 'created_by' => [$new, $old]] as $column => $ascending) {
        $list->sortTable($column, 'asc')->assertCanSeeTableRecords($ascending, inOrder: true)
            ->sortTable($column, 'desc')->assertCanSeeTableRecords(array_reverse($ascending), inOrder: true);
    }
});

it('labels the wildcard option in the current locale', function (string $locale, string $label): void {
    app()->setLocale($locale);

    Livewire::test(CreateRule::class)->assertFormFieldExists(
        'pattern_type',
        fn (Select $field): bool => $field->getOptions()['wildcard'] === $label,
    );
})->with([
    ['ru', 'Шаблон (*)'],
    ['en', 'Wildcard (*)'],
]);
