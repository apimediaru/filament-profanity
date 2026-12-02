<?php

use ApiMedia\FilamentProfanity\Resources\Pages\CreateRule;
use ApiMedia\FilamentProfanity\Resources\Pages\EditRule;
use ApiMedia\FilamentProfanity\Resources\Pages\ListRules;
use ApiMedia\FilamentProfanity\Resources\ProfanityRuleResource;
use ApiMedia\LaravelProfanity\Models\ProfanityRule;
use ApiMedia\Profanity\Contracts\ProfanityContract;
use Filament\Actions\Testing\TestAction;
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
        ->callAction(TestAction::make('toggleActive')->table($record));

    expect($record->refresh()->is_active)->toBeFalse();
    app()->forgetScopedInstances();
    expect(app(ProfanityContract::class)->filter('лотос.'))->toBe('лотос.');

    Livewire::test(ListRules::class)
        ->callAction(TestAction::make('toggleActive')->table($record));
    expect($record->refresh()->is_active)->toBeTrue();
});
