# Filament Profanity

Ресурс Filament 5 для правил фильтра ненормативной лексики. Требуются PHP 8.4+ и Laravel 12 (от 12.40) или 13. Сохранённые в панели правила использует Laravel-адаптер.

## Установка

```bash
composer require apimediaru/laravel-profanity:^0.1 apimediaru/filament-profanity:^0.1
php artisan vendor:publish --tag=profanity-config
```

Для новой таблицы опубликуйте миграцию адаптера и запустите её.

```bash
php artisan vendor:publish --tag=profanity-migrations
php artisan migrate
```

Задайте модель в `config/profanity.php`.

```php
'model' => \ApiMedia\LaravelProfanity\Models\ProfanityRule::class,
```

Добавьте плагин в метод `panel()` вашего `PanelProvider`.

```php
use ApiMedia\FilamentProfanity\ProfanityPlugin;

return $panel->plugin(
    ProfanityPlugin::make()
        ->navigationGroup('Модерация')
        ->authorUsing(fn () => auth()->id()),
);
```

Стандартный путь ресурса в панели — `profanity-rules`, в том числе для подклассов. Настройки можно задать отдельно для каждой панели через `navigationGroup()`, `navigationIcon()`, `navigationSort()`, `navigationLabel()`, `modelLabel()`, `pluralModelLabel()` и `slug()`.

## Модель сайта

Для существующей таблицы укажите её модель в `profanity.model`. Схема ниже подходит для таблицы с `pattern`, `pattern_type`, `is_active`, `created_by` и уникальностью по паттерну. Trait `SoftDeletes` предполагает колонку `deleted_at`. При отсутствии автора или активности передайте `authorColumn: null` или `activeColumn: null` соответственно.

```php
namespace App\Models;

use ApiMedia\LaravelProfanity\Concerns\HasProfanityRules;
use ApiMedia\LaravelProfanity\Contracts\ProfanityRuleModel;
use ApiMedia\LaravelProfanity\ProfanityRuleSchema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class SiteProfanityRule extends Model implements ProfanityRuleModel
{
    use HasProfanityRules, SoftDeletes;

    protected $fillable = ['pattern', 'pattern_type', 'is_active', 'created_by', 'severity'];

    public static function profanityRuleSchema(): ProfanityRuleSchema
    {
        return new ProfanityRuleSchema(
            effectColumn: null,
            uniqueByPattern: true,
            noteColumn: null,
        );
    }
}
```

Имена колонок и режим уникальности берутся из схемы модели. При `effectColumn: null` форма опускает выбор действия. Для стандартного маппинга адаптер применяет такие правила как запреты. При переопределении `toProfanityRule()` валидация и пометка строк используют тот же маппинг.

`authorUsing()` вызывается при создании записи, если схема объявляет колонку автора. Колонка должна допускать массовое присваивание. Колбэк может вернуть числовой или строковый ключ, либо `null`. При отсутствии колбэка значение при создании определяют умолчания модели и базы. По умолчанию таблица показывает идентификатор автора.

## Расширение формы и таблицы

`modifyFormUsing()` получает схему с карточкой «Правило», в которой собраны поля плагина. В примере сайт добавляет карточку «Модерация» для своего поля `severity` и выводит имя автора через связь `author()` модели.

```php
use ApiMedia\FilamentProfanity\ProfanityPlugin;
use App\Models\SiteProfanityRule;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

$plugin = ProfanityPlugin::make()
    ->authorUsing(fn () => auth()->id())
    ->modifyFormUsing(function (Schema $schema): void {
        $schema->components([
            ...$schema->getComponents(withHidden: true),
            Section::make('Модерация')
                ->columnSpanFull()
                ->schema([
                    TextInput::make('severity')->label('Важность')->required(),
                ]),
        ]);
    })
    ->modifyTableUsing(function (Table $table): void {
        $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('author'))
            ->pushColumns([
                TextColumn::make('severity')->label('Важность'),
                TextColumn::make(SiteProfanityRule::profanityRuleSchema()->authorColumn)
                    ->label('Автор')
                    ->state(fn (SiteProfanityRule $record) => $record->author?->name),
            ]);
    });
```

Для полной перестройки формы передайте в `$schema->components()` новый список компонентов. Поля карточки «Правило» доступны через `$section->getChildSchema()->getComponents(withHidden: true)`, их можно перенести в другую раскладку с сохранением настроенной валидации.

`pushColumns()` заменяет колонку с тем же именем. Для более глубокой настройки унаследуйте `ApiMedia\FilamentProfanity\Resources\ProfanityRuleResource` и передайте потомка в `->resource(SiteRuleResource::class)`. Потомок по умолчанию использует пакетные страницы `ListRules`, `CreateRule` и `EditRule` из `ApiMedia\FilamentProfanity\Resources\Pages`. Их можно наследовать, сохраняя заголовочные действия через `parent::getHeaderActions()`. Для подмены страницы в потомке ресурса переопределите `getRulePageClasses()`:

```php
protected static function getRulePageClasses(): array
{
    return [...parent::getRulePageClasses(), 'edit' => SiteEditRule::class];
}
```

Ключи `index`, `create` и `edit` соответствуют страницам списка, создания и правки. Пути и имена маршрутов остаются прежними.

## Права, корзина и фильтрация

- Панель отвечает за аутентификацию. Filament использует Laravel-политику настроенной модели. Массовые операции проверяют разрешение для группы и каждой записи. Переключение активности требует права на изменение.
- Если в `profanity.model` отсутствует корректная модель, пункт меню скрыт, а прямой URL ресурса возвращает 403.
- Для дополнительной проверки на уровне панели передайте `->canAccessUsing(fn (): bool => Filament::auth()->user()?->can('access_section_management') ?? false)`, где `Filament` — `Filament\Facades\Filament`. Доступ требует разрешения и от политики модели, и от колбэка.
- С `SoftDeletes` доступны корзина, восстановление и окончательное удаление. Запись из корзины можно открыть на правку. Заголовок страницы показывает действия, доступные по состоянию записи и политике. При конфликте восстановление пропускает запись и сообщает идентификатор существующего правила. Проверка следует режиму уникальности модели. Для защиты от параллельных записей задайте соответствующее уникальное ограничение в БД.
- Для собственного расположения используйте `ApiMedia\FilamentProfanity\Actions\RestoreProfanityRuleAction::make()`. Фабрика возвращает стандартное действие Filament с проверкой на дубликат и принимает необязательное имя. В контексте без автоматической проверки политики задайте авторизацию действия через `authorize()`.
- Если валидатор нашёл совпадение в корзине, уполномоченный пользователь может восстановить запись ссылкой под ошибкой. Черновик формы остаётся на месте.
- Невалидные сохранённые строки отмечены в списке. Подсказка показывает причину. Изменения правил видны при следующем разрешении `ProfanityContract` в новом scope запроса или задания.
- Встроенные словари и исключения настраиваются в адаптере. Ресурс редактирует правила выбранной Eloquent-модели.

Опубликовать переводы на русский и английский можно командой:

```bash
php artisan vendor:publish --tag=filament-profanity-translations
```

Метки действий «Запретить» и «Разрешить» и ошибки валидации поставляет адаптер. Они публикуются через `profanity-translations`.

## Разработка

```bash
composer install
composer test
vendor/bin/pest --order-by=random
composer lint
composer analyse
composer validate --strict
bash .github/tests/workbench.sh
```

Для локальной панели выполните `composer workbench:build` и `composer workbench:serve`, затем откройте `http://localhost:8000/admin/profanity-rules`. Workbench использует отдельную SQLite-базу и локальную панель без входа. Тесты Pest используют Testbench и SQLite в памяти.

Лицензия [MIT](LICENSE).

## Отладка фильтра

Включите страницу через `ProfanityPlugin::make()->debugger()`. В списке правил появится кнопка «Отладка фильтра». Страница использует фильтр текущего запроса, показывает маску и правила для выбранного фрагмента. Доступ определяется ресурсом, ссылка на правку — политикой записи. Введённый текст существует только в состоянии страницы.

Лимит по умолчанию — 2000 символов. Для настройки используйте `->debugger(maxLength: 500)`. Для замены страницы передайте класс наследника `ApiMedia\FilamentProfanity\Resources\Pages\DebugRules` первым аргументом. Без вызова `debugger()` маршрут отсутствует.
