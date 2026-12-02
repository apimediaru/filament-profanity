<?php

use ApiMedia\FilamentProfanity\Resources\Pages\CreateRule;
use ApiMedia\FilamentProfanity\Resources\Pages\EditRule;
use ApiMedia\FilamentProfanity\Resources\Pages\ListRules;
use ApiMedia\FilamentProfanity\Resources\ProfanityRuleResource;
use ApiMedia\FilamentProfanity\Tests\Fixtures\KeepRulesPolicy;
use ApiMedia\FilamentProfanity\Tests\Fixtures\TrashableRule;
use ApiMedia\LaravelProfanity\Models\ProfanityRule;
use Filament\Actions\Testing\TestAction;
use Illuminate\Auth\GenericUser;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;

it('deletes, restores and force deletes individual rules from the list', function (): void {
    $rule = ProfanityRule::create(['pattern' => 'лотос', 'pattern_type' => 'exact']);

    $list = Livewire::test(ListRules::class)
        ->callAction(TestAction::make('delete')->table($rule))
        ->assertCanNotSeeTableRecords([$rule])
        ->filterTable('trashed', false)
        ->assertCanSeeTableRecords([$rule])
        ->callAction(TestAction::make('restore')->table($rule))
        ->assertCanNotSeeTableRecords([$rule]);
    expect($rule->refresh()->trashed())->toBeFalse();

    $rule->delete();
    $list->callAction(TestAction::make('forceDelete')->table($rule));
    expect(ProfanityRule::withTrashed()->find($rule->getKey()))->toBeNull();
});

it('cancels a restore when a live rule has the same pattern', function (): void {
    Config::set('profanity.model', TrashableRule::class);
    $trashed = TrashableRule::create(['expression' => 'лотос', 'kind' => 'wildcard']);
    $trashed->delete();
    $live = TrashableRule::create(['expression' => 'лотос', 'kind' => 'exact']);

    Livewire::test(ListRules::class)
        ->filterTable('trashed', false)
        ->callAction(TestAction::make('restore')->table($trashed))
        ->assertNotified('Активное правило с таким паттерном уже есть: #'.$live->getKey());

    expect($trashed->refresh()->trashed())->toBeTrue();
});

it('bulk deletes, restores each nonconflicting rule and force deletes the remaining trash', function (): void {
    Config::set('profanity.model', TrashableRule::class);
    $conflicting = TrashableRule::create(['expression' => 'лотос', 'kind' => 'exact']);
    $restorable = TrashableRule::create(['expression' => 'персик', 'kind' => 'exact']);

    $list = Livewire::test(ListRules::class)
        ->selectTableRecords([$conflicting, $restorable])
        ->callAction(TestAction::make('delete')->table()->bulk())
        ->assertCanNotSeeTableRecords([$conflicting, $restorable]);

    $live = TrashableRule::create(['expression' => 'лотос', 'kind' => 'wildcard']);

    $list->filterTable('trashed', false)
        ->assertCanSeeTableRecords([$conflicting, $restorable])
        ->selectTableRecords([$conflicting, $restorable])
        ->callAction(TestAction::make('restore')->table()->bulk())
        ->assertCanSeeTableRecords([$conflicting])
        ->assertCanNotSeeTableRecords([$restorable]);

    expect($conflicting->refresh()->trashed())->toBeTrue()
        ->and($restorable->refresh()->trashed())->toBeFalse()
        ->and($live->refresh()->trashed())->toBeFalse();

    $list->selectTableRecords([$conflicting])
        ->callAction(TestAction::make('forceDelete')->table()->bulk());
    expect(TrashableRule::withTrashed()->find($conflicting->getKey()))->toBeNull();
});

it('honors the model policy for delete and activity actions', function (): void {
    $this->actingAs(new GenericUser(['id' => 7]));
    Gate::policy(ProfanityRule::class, KeepRulesPolicy::class);
    $rule = ProfanityRule::create(['pattern' => 'лотос', 'pattern_type' => 'exact']);

    Livewire::test(ListRules::class)
        ->assertActionHidden(TestAction::make('delete')->table($rule))
        ->assertActionHidden(TestAction::make('delete')->table()->bulk())
        ->assertActionHidden(TestAction::make('toggleActive')->table($rule));
});

it('offers a policy-backed restore beside a trash validation error and keeps the draft', function (): void {
    $record = ProfanityRule::create(['pattern' => 'лотос', 'pattern_type' => 'exact']);
    $record->delete();
    $restore = TestAction::make('restoreTrashedRule')->schemaComponent('pattern', 'form');

    $create = Livewire::test(CreateRule::class)
        ->assertDontSee('Восстановить правило из корзины')
        ->fillForm(['pattern' => 'лотос', 'note' => 'Черновик'])
        ->call('create')
        ->assertHasFormErrors(['pattern'])
        ->assertSee(__('profanity::validation.trashed'))
        ->assertSee('Восстановить правило из корзины')
        ->assertActionVisible($restore)
        ->callAction($restore)
        ->assertHasNoFormErrors()
        ->assertFormSet(['pattern' => 'лотос', 'note' => 'Черновик'])
        ->assertDontSee('Восстановить правило из корзины');

    expect($record->refresh()->trashed())->toBeFalse();
    $create->call('create')
        ->assertHasFormErrors(['pattern'])
        ->assertSee(__('profanity::validation.duplicate'));
});

it('hides the validation restore action when the model policy forbids restoration', function (): void {
    $this->actingAs(new GenericUser(['id' => 7]));
    Gate::policy(ProfanityRule::class, KeepRulesPolicy::class);
    $record = ProfanityRule::create(['pattern' => 'лотос', 'pattern_type' => 'exact']);
    $record->delete();

    Livewire::test(CreateRule::class)
        ->fillForm(['pattern' => 'лотос'])
        ->call('create')
        ->assertHasFormErrors(['pattern'])
        ->assertDontSee('Восстановить правило из корзины');
    expect($record->refresh()->trashed())->toBeTrue();
});

it('restores the conflicting trash from edit form without changing the edited rule', function (): void {
    $edited = ProfanityRule::create(['pattern' => 'лотос', 'pattern_type' => 'exact']);
    $trashed = ProfanityRule::create(['pattern' => 'слива', 'pattern_type' => 'exact']);
    $trashed->delete();

    Livewire::test(EditRule::class, ['record' => $edited->getKey()])
        ->assertDontSee('Восстановить правило из корзины')
        ->fillForm(['pattern' => '[', 'pattern_type' => 'regex'])
        ->call('save')
        ->assertHasFormErrors(['pattern'])
        ->assertDontSee('Восстановить правило из корзины')
        ->fillForm(['pattern' => 'слива', 'pattern_type' => 'exact'])
        ->call('save')
        ->assertHasFormErrors(['pattern'])
        ->assertSee('Восстановить правило из корзины')
        ->callAction(TestAction::make('restoreTrashedRule')->schemaComponent('pattern', 'form'))
        ->assertHasNoFormErrors()
        ->assertDontSee('Восстановить правило из корзины');

    expect($edited->refresh()->pattern)->toBe('лотос')
        ->and($trashed->refresh()->trashed())->toBeFalse();
});

it('restores only trashed rows when the selected rows include a live rule', function (): void {
    $live = ProfanityRule::create(['pattern' => 'лотос', 'pattern_type' => 'exact']);
    $trashed = ProfanityRule::create(['pattern' => 'слива', 'pattern_type' => 'exact']);
    $trashed->delete();

    $restored = [];
    ProfanityRule::restored(function (ProfanityRule $record) use (&$restored): void {
        $restored[] = $record->getKey();
    });

    Livewire::test(ListRules::class)
        ->filterTable('trashed', true)
        ->selectTableRecords([$live, $trashed])
        ->callAction(TestAction::make('restore')->table()->bulk());

    expect($restored)->toBe([$trashed->getKey()]);
});

it('opens a trashed rule and restores it from the edit header', function (): void {
    $record = ProfanityRule::create(['pattern' => 'лотос', 'pattern_type' => 'exact']);
    $record->delete();

    $this->get(ProfanityRuleResource::getUrl('edit', ['record' => $record]))->assertOk();

    Livewire::test(EditRule::class, ['record' => $record->getKey()])
        ->assertActionHidden('delete')
        ->assertActionVisible('forceDelete')
        ->callAction('restore')
        ->assertActionVisible('delete')
        ->assertActionHidden('restore')
        ->assertActionHidden('forceDelete');
    expect($record->refresh()->trashed())->toBeFalse();
});

it('cancels a conflicting restore from the edit header', function (): void {
    Config::set('profanity.model', TrashableRule::class);
    $record = TrashableRule::create(['expression' => 'лотос', 'kind' => 'exact']);
    $record->delete();
    $live = TrashableRule::create(['expression' => 'лотос', 'kind' => 'wildcard']);

    Livewire::test(EditRule::class, ['record' => $record->getKey()])
        ->callAction('restore')
        ->assertNotified('Активное правило с таким паттерном уже есть: #'.$live->getKey());
    expect($record->refresh()->trashed())->toBeTrue();
});

it('resolves the trash hint once per round trip with the current form state', function (): void {
    $first = ProfanityRule::create(['pattern' => 'лотос', 'pattern_type' => 'exact']);
    $second = ProfanityRule::create(['pattern' => 'слива', 'pattern_type' => 'exact']);
    $first->delete();
    $second->delete();
    $form = Livewire::test(CreateRule::class)->fillForm(['pattern' => 'лотос']);

    DB::enableQueryLog();
    $form->call('create')->assertSee('Восстановить правило из корзины');
    expect(count(DB::getQueryLog()))->toBeLessThanOrEqual(5);

    DB::flushQueryLog();
    $form->fillForm(['note' => 'Черновик'])->assertSee('Восстановить правило из корзины');
    expect(count(DB::getQueryLog()))->toBeLessThanOrEqual(3);
    DB::disableQueryLog();

    $first->forceDelete();
    $form->call('$refresh')->assertDontSee('Восстановить правило из корзины');

    $form->fillForm(['pattern' => 'слива'])
        ->callAction(TestAction::make('restoreTrashedRule')->schemaComponent('pattern', 'form'))
        ->assertFormSet(['note' => 'Черновик']);
    expect($second->refresh()->trashed())->toBeFalse();
});

it('hides edit header actions forbidden by the model policy', function (): void {
    $record = ProfanityRule::create(['pattern' => 'лотос', 'pattern_type' => 'exact']);
    $this->actingAs(new GenericUser(['id' => 7]));
    Gate::before(fn (GenericUser $user, string $ability): ?bool => in_array($ability, ['delete', 'restore', 'forceDelete'], true) ? false : null);

    Livewire::test(EditRule::class, ['record' => $record->getKey()])
        ->assertActionHidden('delete');

    $record->delete();

    Livewire::test(EditRule::class, ['record' => $record->getKey()])
        ->assertActionHidden('restore')
        ->assertActionHidden('forceDelete');
});
