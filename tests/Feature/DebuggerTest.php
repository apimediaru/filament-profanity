<?php

use ApiMedia\FilamentProfanity\Resources\Pages\DebugRules;
use ApiMedia\FilamentProfanity\Tests\Fixtures\CustomDebugRules;
use ApiMedia\FilamentProfanity\Tests\Fixtures\CustomRuleResource;
use ApiMedia\LaravelProfanity\Models\ProfanityRule;
use ApiMedia\Profanity\Contracts\ProfanityContract;
use Filament\Facades\Filament;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;

it('registers the debugger and its button only for the enabled panel', function (): void {
    $this->get('/admin/profanity-rules/debug')->assertNotFound();
    $this->get('/admin/profanity-rules')->assertOk()->assertDontSee('Отладка фильтра');
    $this->get('/custom/dictionary')->assertOk()->assertSee('Отладка фильтра');
    $this->get('/custom/dictionary/debug')->assertOk()->assertSee('Текст для проверки')
        ->assertSee('Введите или вставьте текст…')->assertSee('Результат появится после ввода текста.')
        ->assertSee('Причина решения');
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Livewire::test(DebugRules::class)->assertForbidden();
});

it('explains overlaps and links database rules according to update permission', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('custom'));
    $this->actingAs(new User);
    $editable = true;
    Gate::before(function ($user, $ability) use (&$editable) {
        return $ability === 'update' ? $editable : true;
    });
    $record = ProfanityRule::create(['pattern' => 'лотос', 'pattern_type' => 'exact']);
    config(['profanity.dictionaries' => ['garden' => ['roots' => ['лот']]], 'profanity.allow' => ['сад']]);
    $url = CustomRuleResource::getUrl('edit', ['record' => $record]);
    $page = Livewire::test(CustomDebugRules::class)->set('text', 'лотос сад')
        ->assertSee('***** сад')->assertSee('Фильтр применил маску')->assertSee('garden')
        ->assertSee('database')->assertSee('#'.$record->getKey())->assertSee($url);
    $page->set('selected', 1)->assertSee('Разрешает')->assertDontSee($url);
    $editable = false;
    $page->set('selected', 0)->assertSee('#'.$record->getKey())->assertDontSee($url);
    $page->set('text', str_repeat('а', 81))->assertSee('Максимальная длина')->assertDontSee('После фильтрации');
    Filament::getCurrentPanel()->getPlugin('filament-profanity')->canAccessUsing(fn () => false);
    $page->set('text', 'лотос')->assertForbidden();
});

it('shows the live filter result when the host supplies a filter without explanations', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('custom'));
    app()->instance(ProfanityContract::class, new class implements ProfanityContract
    {
        public function filter(string $text): string
        {
            return '[скрыто]';
        }

        public function contains(string $text): bool
        {
            return true;
        }
    });
    Livewire::test(CustomDebugRules::class)->set('text', 'текст')->assertSee('[скрыто]')
        ->assertSee('Фильтр применил маску')->assertSee('не поддерживает подробный разбор');
});
