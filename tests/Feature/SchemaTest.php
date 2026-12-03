<?php

use ApiMedia\FilamentProfanity\Resources\Pages\CreateRule;
use ApiMedia\FilamentProfanity\Resources\Pages\EditRule;
use ApiMedia\FilamentProfanity\Resources\Pages\ListRules;
use ApiMedia\FilamentProfanity\Tests\Fixtures\SiteRule;
use ApiMedia\LaravelProfanity\Models\ProfanityRule;
use ApiMedia\LaravelProfanity\ProfanityRuleInspector;
use Filament\Actions\Testing\TestAction;
use Filament\Forms\Components\Field;
use Filament\Schemas\Components\Section;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

it('groups the rule fields in one translated card', function (string $model, string $locale, string $heading, array $fields): void {
    Config::set('profanity.model', $model);
    app()->setLocale($locale);

    $form = Livewire::test(CreateRule::class)->instance()->getSchema('form');
    $components = $form->getComponents();

    expect($components)->toHaveCount(1);
    [$card] = $components;
    expect($card)->toBeInstanceOf(Section::class)
        ->and($card->getHeading())->toBe($heading)
        ->and(array_map(fn (Field $field): string => $field->getName(), $card->getChildSchema()->getComponents()))
        ->toEqualCanonicalizing($fields);
})->with([
    'standard rule in Russian' => [ProfanityRule::class, 'ru', 'Правило', ['pattern', 'pattern_type', 'effect', 'is_active', 'note']],
    'standard rule in English' => [ProfanityRule::class, 'en', 'Rule', ['pattern', 'pattern_type', 'effect', 'is_active', 'note']],
    'site rule without optional fields' => [SiteRule::class, 'ru', 'Правило', ['expression', 'kind']],
]);

it('uses the columns of a site model with no optional fields', function (): void {
    Config::set('profanity.model', SiteRule::class);

    Livewire::test(CreateRule::class)
        ->assertFormFieldExists('expression')
        ->assertFormFieldExists('kind')
        ->assertFormFieldDoesNotExist('effect')
        ->assertFormFieldDoesNotExist('note')
        ->assertFormFieldDoesNotExist('is_active')
        ->fillForm(['expression' => ' лотос '])
        ->call('create')
        ->assertHasNoFormErrors();

    $record = SiteRule::sole();
    expect($record->expression)->toBe('лотос');

    Livewire::test(EditRule::class, ['record' => $record->getKey()])
        ->assertFormSet(['expression' => 'лотос', 'kind' => 'exact']);

    $list = Livewire::test(ListRules::class)
        ->assertCanSeeTableRecords([$record])
        ->assertTableColumnExists('expression')
        ->assertTableColumnExists('kind')
        ->assertTableColumnDoesNotExist('effect')
        ->assertTableColumnDoesNotExist('created_by')
        ->assertTableColumnDoesNotExist('is_active')
        ->assertTableFilterExists('kind');

    expect(array_keys($list->instance()->getTable()->getFilters()))->toBe(['kind']);
    $list->assertActionDoesNotExist(TestAction::make('toggleActive')->table($record));
});

it('shows rule metadata and filters by type, effect and activity', function (): void {
    $record = ProfanityRule::create(['pattern' => 'лотос', 'pattern_type' => 'exact', 'is_active' => true]);
    $allow = ProfanityRule::create(['pattern' => 'слива', 'pattern_type' => 'exact', 'effect' => 'allow']);
    $regex = ProfanityRule::create(['pattern' => 'абрикос', 'pattern_type' => 'regex', 'is_active' => false]);

    Livewire::test(ListRules::class)
        ->assertTableColumnExists('effect')
        ->assertTableColumnExists('pattern_type')
        ->assertTableColumnExists('is_active')
        ->assertTableColumnExists('created_by')
        ->assertTableColumnExists('created_at')
        ->assertSee('Точное совпадение')
        ->filterTable('pattern_type', 'exact')
        ->assertCanNotSeeTableRecords([$regex])
        ->filterTable('effect', 'block')
        ->assertCanSeeTableRecords([$record])
        ->assertCanNotSeeTableRecords([$allow])
        ->filterTable('is_active', false)
        ->assertCanNotSeeTableRecords([$record]);
});

it('marks a broken regex and unknown saved types or effects without breaking the list', function (): void {
    DB::table('profanity_rules')->insert([
        ['pattern' => '[', 'pattern_type' => 'regex', 'effect' => 'block'],
        ['pattern' => 'тип', 'pattern_type' => 'unknown-type', 'effect' => 'block'],
        ['pattern' => 'эффект', 'pattern_type' => 'exact', 'effect' => 'unknown-effect'],
        ['pattern' => 'лотос', 'pattern_type' => 'exact', 'effect' => 'block'],
    ]);

    $component = Livewire::test(ListRules::class)
        ->assertCanSeeTableRecords(ProfanityRule::all())
        ->assertSee('unknown-type')
        ->assertSee('unknown-effect');

    $html = $component->html();
    expect(substr_count($html, 'Невалидно, не применяется'))->toBe(3);
    foreach (ProfanityRule::query()->where('pattern', '!=', 'лотос')->get() as $record) {
        expect($html)->toContain(e(ProfanityRuleInspector::inspect($record)['reason']));
    }
});
