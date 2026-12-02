<?php

namespace ApiMedia\FilamentProfanity\Tests;

use ApiMedia\FilamentProfanity\Tests\Fixtures\CustomPanelProvider;
use ApiMedia\FilamentProfanity\Tests\Fixtures\TestPanelProvider;
use ApiMedia\LaravelProfanity\Models\ProfanityRule;
use Filament\Facades\Filament;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Orchestra\Testbench\Concerns\WithWorkbench;
use Orchestra\Testbench\TestCase as OrchestraTestCase;

abstract class TestCase extends OrchestraTestCase
{
    use WithWorkbench;

    protected $enablesPackageDiscoveries = true;

    protected function getPackageProviders($app): array
    {
        return [...parent::getPackageProviders($app), TestPanelProvider::class, CustomPanelProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]);
        $app['config']->set('profanity.model', ProfanityRule::class);
        $app['config']->set('app.locale', 'ru');
    }

    protected function defineDatabaseMigrations(): void
    {
        (require __DIR__.'/../vendor/apimediaru/laravel-profanity/database/migrations/create_laravel_profanity_rules_table.php')->up();

        Schema::create('site_rules', function (Blueprint $table): void {
            $table->id();
            $table->string('expression');
            $table->string('kind');
            $table->string('category')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Filament::bootCurrentPanel();
    }
}
