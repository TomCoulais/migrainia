{{--
    Pop-up « Quelle était l'intensité ? » affichée juste après l'arrêt du chrono.
    0-10 groupés par niveau, aux couleurs du calendrier, chiffre toujours visible.
--}}
@props(['duration'])

@php
    $classes = [
        'light' => 'bg-intensity-light text-on-intensity-light',
        'moderate' => 'bg-intensity-moderate text-on-intensity-moderate',
        'strong' => 'bg-intensity-strong text-on-intensity-strong',
        'severe' => 'bg-intensity-severe text-on-intensity-severe',
    ];
@endphp

<div
    class="fixed inset-0 z-50 flex items-end justify-center bg-judge-950/70 lg:items-center lg:p-6"
    role="dialog"
    aria-modal="true"
    aria-labelledby="intensity-title"
    x-data
    x-init="$nextTick(() => $el.querySelector('button')?.focus())"
    x-on:keydown.escape.window="$wire.skipIntensity()"
>
    <div class="flex max-h-[92dvh] w-full max-w-md flex-col gap-5 overflow-y-auto rounded-t-3xl border-t-2 border-border-strong bg-dialog p-6 pb-safe lg:rounded-3xl lg:border-2 lg:pb-6">
        <div class="flex flex-col gap-1">
            <h2 id="intensity-title" class="text-2xl font-semibold">Quelle était l’intensité ?</h2>
            <p class="text-sm text-fg-secondary">Migraine de {{ $duration }} enregistrée. 0 = aucune douleur, 10 = la pire.</p>
        </div>

        @foreach (\App\Models\Migraine::LEVEL_VALUES as $level => $values)
            <div class="flex flex-col gap-2">
                <p class="text-sm font-medium text-fg-secondary">
                    {{ \App\Models\Migraine::LEVEL_LABELS[$level] }}
                    <span class="text-fg-secondary">({{ $values[0] }}-{{ end($values) }})</span>
                </p>
                <div class="grid grid-cols-4 gap-2">
                    @foreach ($values as $value)
                        <button
                            type="button"
                            wire:click="pickIntensity({{ $value }})"
                            aria-label="{{ $value }} sur 10, {{ mb_strtolower(\App\Models\Migraine::LEVEL_LABELS[$level]) }}"
                            class="min-h-14 rounded-2xl text-2xl font-semibold {{ $classes[$level] }} active:ring-4 active:ring-fg"
                        >{{ $value }}</button>
                    @endforeach
                </div>
            </div>
        @endforeach

        <button type="button" wire:click="skipIntensity" class="min-h-14 rounded-full border border-border-strong bg-surface-elevated text-lg font-semibold text-fg">
            Plus tard
        </button>
    </div>
</div>
