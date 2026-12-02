#!/usr/bin/env bash
set -euo pipefail

tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
mkdir "$tmp/dist"
git archive "${RELEASE_TREE:-HEAD}" | tar -xf - -C "$tmp/dist"
package=$(composer show --self --name-only)

composer create-project --no-install --no-scripts --no-interaction laravel/laravel "$tmp/app" "^${1:-13.0}"
cd "$tmp/app"
composer config repositories.release path "$tmp/dist"
COMPOSER_MIRROR_PATH_REPOS=1 composer require "$package:@dev" --update-no-dev --prefer-dist --no-interaction --no-progress

export DB_CONNECTION=sqlite DB_DATABASE=:memory: CACHE_STORE=array
php artisan config:cache
php -r '
use ApiMedia\FilamentProfanity\FilamentProfanityServiceProvider;
use ApiMedia\FilamentProfanity\ProfanityPlugin;
use ApiMedia\FilamentProfanity\Resources\ProfanityRuleResource;
use ApiMedia\LaravelProfanity\Models\ProfanityRule;
use Filament\Panel;

require "vendor/autoload.php";
$app = require "bootstrap/app.php";
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (! $app->configurationIsCached() || ! $app->getProvider(FilamentProfanityServiceProvider::class)) {
    throw new RuntimeException("Package discovery or config caching failed.");
}
$app["config"]->set("profanity.model", ProfanityRule::class);
$panel = Panel::make()->id("test")->plugin(ProfanityPlugin::make());
if ($panel->getResources() !== [ProfanityRuleResource::class] || ProfanityRuleResource::getModel() !== ProfanityRule::class) {
    throw new RuntimeException("Resource registration failed.");
}
'

php artisan vendor:publish --tag=filament-profanity-translations
for locale in en ru; do
    cmp "vendor/$package/lang/$locale/rules.php" "lang/vendor/filament-profanity/$locale/rules.php"
done
