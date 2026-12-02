<?php

namespace ApiMedia\FilamentProfanity\Actions;

use ApiMedia\LaravelProfanity\Contracts\ProfanityRuleModel;
use ApiMedia\LaravelProfanity\ProfanityRuleInspector;
use Filament\Actions\RestoreAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;
use Throwable;

final class RestoreProfanityRuleAction
{
    public static function make(?string $name = null): RestoreAction
    {
        return RestoreAction::make($name)
            ->before(function (RestoreAction $action, Model&ProfanityRuleModel $record): void {
                if (! self::isTrashed($record)) {
                    $action->cancel();
                }

                if (($conflict = self::conflict($record)) === null) {
                    return;
                }

                Notification::make()->danger()->title($conflict)->send();
                $action->cancel();
            });
    }

    /** @internal */
    public static function bulk(): RestoreBulkAction
    {
        return RestoreBulkAction::make()
            ->authorizeIndividualRecords()
            ->using(function (RestoreBulkAction $action, iterable $records): void {
                foreach ($records as $record) {
                    if (! self::isTrashed($record)) {
                        $action->reportBulkProcessingFailure('outside-trash', __('filament-profanity::rules.restore_only_trashed'));

                        continue;
                    }

                    try {
                        if (($conflict = self::conflict($record)) !== null) {
                            $action->reportBulkProcessingFailure($conflict, $conflict);

                            continue;
                        }

                        if (! $record->restore()) {
                            $action->reportBulkProcessingFailure();
                        }
                    } catch (Throwable $exception) {
                        $action->reportBulkProcessingFailure();
                        report($exception);
                    }
                }
            });
    }

    private static function isTrashed(Model $record): bool
    {
        return method_exists($record, 'trashed') && $record->trashed();
    }

    private static function conflict(Model&ProfanityRuleModel $record): ?string
    {
        $id = ProfanityRuleInspector::liveDuplicateOf($record);

        return $id === null ? null : __('filament-profanity::rules.restore_conflict', ['id' => $id]);
    }
}
