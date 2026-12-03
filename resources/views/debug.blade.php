<x-filament-panels::page>
    <style>
        .filter-debug { --subtle: #52525b; --surface: #f5f5f5; --line: #d4d4d8; display: grid; grid-template-columns: minmax(0, 1.15fr) minmax(0, 1fr); align-items: start; gap: 1.25rem; overflow-wrap: anywhere }
        .dark .filter-debug { --subtle: #b7b7c1; --surface: #242428; --line: #44444c }
        .filter-debug .stack { display: grid; gap: 1.15rem; min-width: 0 }
        .filter-debug .caption, .filter-debug dt, .filter-debug summary { color: var(--subtle); font-size: .875rem }
        .filter-debug summary { cursor: pointer; padding-block: .4rem }
        .filter-debug .sample { padding: .8rem 1rem; border-radius: .55rem; background: var(--surface); white-space: pre-wrap; margin-top: .35rem }
        .filter-debug .match { cursor: pointer; padding-inline: .2em; border-radius: .2rem; background: #d1fae5; color: #064e3b }
        .filter-debug .match.blocked { background: #ffe4e6; color: #881337 }
        .dark .filter-debug .match { background: #134e4a; color: #ccfbf1 }
        .dark .filter-debug .match.blocked { background: #66313e; color: #ffe4e6 }
        .filter-debug .match[aria-pressed=true] { box-shadow: inset 0 -2px currentColor }
        .filter-debug button:focus-visible, .filter-debug summary:focus-visible { outline: 2px solid currentColor; outline-offset: 3px }
        .filter-debug dl { display: grid; grid-template-columns: min(8.5rem, 40%) minmax(0, 1fr); align-items: baseline; gap: .5rem 1rem; margin-block: .75rem 0; line-height: 1.5rem }
        .filter-debug dl > :is(dt, dd) { margin: 0; line-height: inherit }
        .filter-debug dd code { vertical-align: baseline; line-height: inherit }
        .filter-debug article + article { border-top: 1px solid var(--line); padding-top: 1rem }
        .filter-debug details { border-top: 1px solid var(--line); padding-top: .5rem }
        .filter-debug article details { margin-top: 1rem }
        @media (max-width: 850px) { .filter-debug { grid-template-columns: minmax(0,1fr) } }
    </style>
    <div class="filter-debug">
        <div class="stack">
            <x-filament::section>
                <x-slot name="heading"><label for="profanity-debug-input">{{ __('filament-profanity::debug.input') }}</label></x-slot>
                <x-filament::input.wrapper class="fi-fo-textarea">
                    <textarea id="profanity-debug-input" rows="5" placeholder="{{ __('filament-profanity::debug.placeholder') }}" maxlength="{{ $limit }}"
                        wire:model.live.debounce.500ms="text" x-on:keydown.enter="if (! $event.shiftKey) { $event.preventDefault(); $wire.set('text', $event.target.value) }"></textarea>
                </x-filament::input.wrapper>
                @if (mb_strlen($text) > $limit)
                    <p role="alert">{{ __('filament-profanity::debug.limit', ['max' => $limit]) }}</p>
                @endif
            </x-filament::section>
            <x-filament::section>
                <x-slot name="heading">{{ __('filament-profanity::debug.result') }}</x-slot>
                @if ($ready)
                    <div class="stack">
                        <strong>{{ $found ? __('filament-profanity::debug.found') : __('filament-profanity::debug.clean') }}</strong>
                        @if ($ranges)
                            <div>
                                <h3 class="caption">{{ __('filament-profanity::debug.matches') }}</h3>
                                @php $offset = 0; @endphp
                                <p class="sample">@foreach ($ranges as $i => $range){{ mb_substr($text, $offset, $range['start'] - $offset) }}<button type="button" class="match {{ $range['blocked'] ? 'blocked' : '' }}" aria-pressed="{{ $selected === $i ? 'true' : 'false' }}" wire:click="$set('selected', {{ $i }})">{{ mb_substr($text, $range['start'], $range['end'] - $range['start']) }}</button>@php $offset = $range['end']; @endphp@endforeach{{ mb_substr($text, $offset) }}</p>
                            </div>
                        @endif
                        <div>
                            <h3 class="caption">{{ __('filament-profanity::debug.masked') }}</h3>
                            <p class="sample">{{ $masked }}</p>
                        </div>
                        @if ($report)
                            <details>
                                <summary>{{ __('filament-profanity::debug.summary') }}</summary>
                                <dl>
                                    <dt>{{ __('filament-profanity::debug.order') }}</dt><dd>{{ implode(' → ', array_map(fn ($stage) => __('filament-profanity::debug.stage.'.$stage->value), $report->stages)) }}</dd>
                                    @foreach ($report->dictionarySizes as $key => $count)
                                        <dt>{{ __('filament-profanity::debug.dictionary', ['key' => $key]) }}</dt><dd>{{ __('filament-profanity::debug.rule_count', ['count' => $count]) }}</dd>
                                    @endforeach
                                </dl>
                            </details>
                        @foreach ($report->pcreEvents as $event)
                            <p>{{ __('filament-profanity::debug.'.($event->disabled ? 'disabled' : 'error')) }}
                                {{ $event->dictionaryKey }} {{ $event->rule->pattern ?? '' }}
                                @if (is_array($event->rule?->original) && (is_int($event->rule->original['id'] ?? null) || is_string($event->rule->original['id'] ?? null))) #{{ $event->rule->original['id'] }} @endif
                                · {{ $event->token }} · {{ $event->reason }}</p>
                        @endforeach
                        @endif
                    </div>
                @else
                    <p class="caption">{{ __('filament-profanity::debug.empty_result') }}</p>
                @endif
            </x-filament::section>
        </div>
        <x-filament::section>
            <x-slot name="heading">
                @if ($ready && $hits)
                    {{ __('filament-profanity::debug.fragment', ['text' => mb_substr($text, $ranges[$selected]['start'], $ranges[$selected]['end'] - $ranges[$selected]['start'])]) }}
                @else
                    {{ __('filament-profanity::debug.reason') }}
                @endif
            </x-slot>
            @if ($ready && $hits)
                <div class="stack">
                    @foreach ($hits as $hit)
                        @php
                            $blocked = $hit->effect === \ApiMedia\Profanity\ProfanityEffect::Block;
                            $source = match ($hit->dictionaryKey) {
                                'ru' => __('filament-profanity::debug.russian'),
                                \ApiMedia\LaravelProfanity\ProfanityFilter::DATABASE_DICTIONARY => __('filament-profanity::debug.database'),
                                'allow' => __('filament-profanity::debug.allow_list'),
                                'except' => __('filament-profanity::debug.exclusions'),
                                default => $hit->dictionaryKey,
                            };
                            $id = $hit->dictionaryKey === \ApiMedia\LaravelProfanity\ProfanityFilter::DATABASE_DICTIONARY && is_array($hit->rule->original) ? ($hit->rule->original['id'] ?? null) : null;
                        @endphp
                        <article>
                            <strong>{{ $hit->decisive ? ($blocked ? __('filament-profanity::debug.blocked') : __('filament-profanity::debug.allowed')) : __('filament-profanity::debug.additional') }}</strong>
                            <p>{{ match (true) {
                                $hit->dictionaryKey === 'except' => __('filament-profanity::debug.excluded_reason'),
                                $hit->stage->value === 'phrase' => __('filament-profanity::debug.phrase_reason'),
                                $hit->stage->value === 'root' => __('filament-profanity::debug.root_reason'),
                                $hit->stage->value === 'pattern' => __('filament-profanity::debug.pattern_reason'),
                                default => __('filament-profanity::debug.word_reason'),
                            } }}</p>
                            <dl>
                                <dt>{{ __('filament-profanity::debug.rule') }}</dt><dd><code>{{ $hit->rule->pattern }}</code></dd>
                                <dt>{{ __('filament-profanity::debug.source') }}</dt><dd>{{ $source }}
                                    @if (is_int($id) || is_string($id))
                                        @if (isset($links[$id]))
                                            <x-filament::link :href="$links[$id]">#{{ $id }}</x-filament::link>
                                        @else
                                            #{{ $id }}
                                        @endif
                                    @endif
                                </dd>
                                @if ($hit->original !== $hit->normalized)
                                    <dt>{{ __('filament-profanity::debug.normalization') }}</dt><dd>{{ $hit->original }} → {{ $hit->normalized }}</dd>
                                @endif
                            </dl>
                            <details>
                                <summary>{{ __('filament-profanity::debug.technical') }}</summary>
                                <dl>
                                    <dt>{{ __('filament-profanity::debug.stage_label') }}</dt><dd>{{ __('filament-profanity::debug.stage.'.$hit->stage->value) }}</dd>
                                    <dt>{{ __('filament-profanity::debug.type') }}</dt><dd>{{ __('filament-profanity::rules.types.'.$hit->rule->type->value) }}</dd>
                                    <dt>{{ __('filament-profanity::debug.effect') }}</dt><dd>{{ __('filament-profanity::debug.'.$hit->effect->value) }}</dd>
                                    <dt>{{ __('filament-profanity::debug.dictionary_key') }}</dt><dd><code>{{ $hit->dictionaryKey }}</code></dd>
                                </dl>
                            </details>
                        </article>
                    @endforeach
                </div>
            @elseif (! $ready)
                <p>{{ __('filament-profanity::debug.empty_reason') }}</p>
            @elseif (! $report)
                <p>{{ __('filament-profanity::debug.unavailable') }}</p>
            @else
                <p>{{ __('filament-profanity::debug.no_hits') }}</p>
            @endif
        </x-filament::section>
    </div>
</x-filament-panels::page>
