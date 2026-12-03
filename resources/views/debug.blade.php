<x-filament-panels::page>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,24rem),1fr));gap:1.5rem;align-items:start">
        <div style="display:grid;gap:1.5rem;min-width:0">
            <x-filament::section>
                <label for="profanity-debug-input">{{ __('filament-profanity::debug.input') }}</label>
                <textarea id="profanity-debug-input" rows="5" style="display:block;width:100%" maxlength="{{ $limit }}"
                    wire:model.live.debounce.500ms="text" x-on:keydown.enter="if (! $event.shiftKey) { $event.preventDefault(); $wire.set('text', $event.target.value) }"></textarea>
                @if (mb_strlen($text) > $limit)
                    <p role="alert">{{ __('filament-profanity::debug.limit', ['max' => $limit]) }}</p>
                @endif
            </x-filament::section>
            @if ($ready)
                <x-filament::section>
                    <x-slot name="heading">{{ __('filament-profanity::debug.'.($found ? 'found' : 'clean')) }}</x-slot>
                    @php($offset = 0)
                    <p style="white-space:pre-wrap;overflow-wrap:anywhere">@foreach ($ranges as $i => $range){{ mb_substr($text, $offset, $range['start'] - $offset) }}<button type="button" aria-pressed="{{ $selected === $i ? 'true' : 'false' }}" style="background:{{ $range['blocked'] ? '#fecaca' : '#bbf7d0' }};color:#171717;text-decoration:underline" wire:click="$set('selected', {{ $i }})">{{ mb_substr($text, $range['start'], $range['end'] - $range['start']) }}</button>@php($offset = $range['end'])@endforeach{{ mb_substr($text, $offset) }}</p>
                    <h3>{{ __('filament-profanity::debug.masked') }}</h3>
                    <p style="white-space:pre-wrap;overflow-wrap:anywhere">{{ $masked }}</p>
                    @if (! $report)
                        <p>{{ __('filament-profanity::debug.unavailable') }}</p>
                    @else
                        <p>{{ __('filament-profanity::debug.stages') }} · {{ implode(' → ', array_map(fn ($s) => __('filament-profanity::debug.stage.'.$s->value), $report->stages)) }}</p>
                        @foreach ($report->dictionarySizes as $key => $count)
                            <span>{{ $key }} ({{ $count }})</span>
                        @endforeach
                        @foreach ($report->pcreEvents as $event)
                            <p>{{ __('filament-profanity::debug.'.($event->disabled ? 'disabled' : 'error')) }}
                                {{ $event->dictionaryKey }} {{ $event->rule->pattern ?? '' }}
                                @if (is_array($event->rule?->original) && (is_int($event->rule->original['id'] ?? null) || is_string($event->rule->original['id'] ?? null))) #{{ $event->rule->original['id'] }} @endif
                                · {{ $event->token }} · {{ $event->reason }}</p>
                        @endforeach
                    @endif
                </x-filament::section>
            @endif
        </div>
        @if ($ready && $hits)
            <x-filament::section>
                <x-slot name="heading">{{ __('filament-profanity::debug.details') }}</x-slot>
                @foreach ($hits as $hit)
                    <div style="padding-block:.5rem;overflow-wrap:anywhere">
                        <p>{{ $hit->original }} → {{ $hit->normalized }} → {{ $hit->rule->pattern }}</p>
                        <p>{{ __('filament-profanity::debug.stage.'.$hit->stage->value) }} · {{ __('filament-profanity::rules.types.'.$hit->rule->type->value) }}
                            · {{ __('filament-profanity::debug.'.$hit->effect->value) }}
                            @if ($hit->decisive) · <strong>{{ __('filament-profanity::debug.decisive') }}</strong> @endif
                        </p>
                        <p>{{ $hit->dictionaryKey }}
                            @if ($hit->dictionaryKey === \ApiMedia\LaravelProfanity\ProfanityFilter::DATABASE_DICTIONARY && is_array($hit->rule->original) && (is_int($hit->rule->original['id'] ?? null) || is_string($hit->rule->original['id'] ?? null)))
                                @php($id = $hit->rule->original['id'])
                                @if (isset($links[$id]))
                                    <x-filament::link :href="$links[$id]">#{{ $id }}</x-filament::link>
                                @else
                                    #{{ $id }}
                                @endif
                            @endif
                        </p>
                    </div>
                @endforeach
            </x-filament::section>
        @endif
    </div>
</x-filament-panels::page>
