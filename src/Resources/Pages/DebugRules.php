<?php

namespace ApiMedia\FilamentProfanity\Resources\Pages;

use ApiMedia\FilamentProfanity\ProfanityPlugin;
use ApiMedia\LaravelProfanity\ProfanityFilter;
use ApiMedia\Profanity\Contracts\ExplainsProfanity;
use ApiMedia\Profanity\Contracts\ProfanityContract;
use ApiMedia\Profanity\ProfanityEffect;
use ApiMedia\Profanity\ProfanityHit;
use ApiMedia\Profanity\ProfanityReport;
use Filament\Resources\Pages\Page;

class DebugRules extends Page
{
    use UsesProfanityResource;

    protected string $view = 'filament-profanity::debug';

    public string $text = '';

    public int $selected = 0;

    public static function authorizeResourceAccess(): void
    {
        abort_unless(ProfanityPlugin::forPanel()?->debugPage === static::class && static::getResource()::canAccess(), 403);
    }

    public function getTitle(): string
    {
        return __('filament-profanity::debug.title');
    }

    public function updatedText(): void
    {
        $this->selected = 0;
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $limit = ProfanityPlugin::forPanel()->debugMaxLength;
        if ($this->text === '' || mb_strlen($this->text) > $limit) {
            return ['limit' => $limit, 'ready' => false];
        }

        return ['limit' => $limit, 'ready' => true] + $this->result(app(ProfanityContract::class));
    }

    /** @return array<string, mixed> */
    private function result(ProfanityContract $filter): array
    {
        $report = $filter instanceof ExplainsProfanity ? $filter->explain($this->text) : null;
        $ranges = $report === null ? [] : $this->ranges($report);
        $hits = $ranges[$this->selected]['hits'] ?? [];
        $resource = static::getResource();
        $ids = [];
        foreach ($hits as $hit) {
            if ($hit->dictionaryKey === ProfanityFilter::DATABASE_DICTIONARY && is_array($hit->rule->original)) {
                $id = $hit->rule->original['id'] ?? null;
                if (is_int($id) || is_string($id)) {
                    $ids[] = $id;
                }
            }
        }
        $links = [];
        if ($ids !== []) {
            foreach ($resource::getRecordRouteBindingEloquentQuery()->whereKey(array_unique($ids))->get() as $record) {
                if ($resource::canEdit($record)) {
                    $links[$record->getKey()] = $resource::getUrl('edit', ['record' => $record]);
                }
            }
        }

        return [
            'report' => $report,
            'masked' => $report === null ? $filter->filter($this->text) : $report->masked,
            'found' => in_array(true, array_column($ranges, 'blocked'), true)
                || (($report === null || $report->pcreEvents !== []) && $filter->contains($this->text)),
            'ranges' => $ranges, 'hits' => $hits, 'links' => $links,
        ];
    }

    /** @return list<array{start: int, end: int, hits: list<ProfanityHit>, blocked: bool}> */
    private function ranges(ProfanityReport $report): array
    {
        $ranges = [];
        foreach ($report->hits as $hit) {
            $end = $hit->position + $hit->length;
            $last = array_key_last($ranges);
            if ($last === null || $hit->position >= $ranges[$last]['end']) {
                $ranges[] = ['start' => $hit->position, 'end' => $end, 'hits' => [], 'blocked' => false];
                $last = array_key_last($ranges);
            }
            $ranges[$last]['end'] = max($end, $ranges[$last]['end']);
            $ranges[$last]['hits'][] = $hit;
            if ($hit->decisive && $hit->effect === ProfanityEffect::Block) {
                $ranges[$last]['blocked'] = true;
            }
        }
        $order = array_flip(array_map(fn ($stage) => $stage->value, $report->stages));
        foreach ($ranges as &$range) {
            usort($range['hits'], static fn (ProfanityHit $a, ProfanityHit $b): int => $b->decisive <=> $a->decisive
                ?: $order[$a->stage->value] <=> $order[$b->stage->value]);
        }

        return $ranges;
    }
}
