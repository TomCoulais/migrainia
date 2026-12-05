{{--
    Champs de détails d'une migraine (intensité, côté touché, symptômes, traitement, note).
    Liés à la propriété Livewire "form" (App\Livewire\Forms\MigraineForm).
    Les puces cochées affichent une coche : l'état ne passe jamais par la couleur seule.
--}}
@props(['prefix' => 'form'])

@php
    $intensityClasses = [
        'light' => 'bg-intensity-light text-on-intensity-light',
        'moderate' => 'bg-intensity-moderate text-on-intensity-moderate',
        'strong' => 'bg-intensity-strong text-on-intensity-strong',
        'severe' => 'bg-intensity-severe text-on-intensity-severe',
    ];
    $intensityLabels = \App\Models\Migraine::LEVEL_LABELS;
@endphp

<fieldset class="flex flex-col gap-3">
    <legend class="mb-3 font-semibold">Intensité <span class="font-normal text-fg-muted">(0 = aucune douleur, 10 = la pire)</span></legend>
    {{-- Couleurs du calendrier ; la valeur choisie est entourée et cochée (pas seulement la couleur). --}}
    <div class="grid grid-cols-6 gap-2">
        @foreach (range(0, 10) as $value)
            <label @class([
                'relative flex min-h-12 cursor-pointer items-center justify-center rounded-2xl text-lg font-semibold has-checked:ring-4 has-checked:ring-fg has-checked:ring-offset-2 has-checked:ring-offset-bg has-focus-visible:ring-2 has-focus-visible:ring-fg',
                $intensityClasses[\App\Models\Migraine::levelFor($value)],
            ])>
                <input type="radio" wire:model="{{ $prefix }}.intensity" value="{{ $value }}" class="peer sr-only" aria-label="{{ $value }} sur 10, {{ mb_strtolower($intensityLabels[\App\Models\Migraine::levelFor($value)]) }}" />
                {{ $value }}
                <span class="absolute -top-1.5 -right-1.5 hidden rounded-full bg-fg p-0.5 text-bg peer-checked:block"><flux:icon.check class="size-3" /></span>
            </label>
        @endforeach
        <button type="button" wire:click="$set('{{ $prefix }}.intensity', null)" class="min-h-12 rounded-2xl text-sm text-fg-secondary underline underline-offset-4">
            Effacer
        </button>
    </div>
    <flux:error name="{{ $prefix }}.intensity" />
</fieldset>

<fieldset class="flex flex-col gap-3">
    <legend class="mb-3 font-semibold">Côté touché</legend>
    <div class="grid grid-cols-3 gap-2">
        @foreach (config('migrainia.sides') as $key => $label)
            <label class="flex min-h-12 cursor-pointer items-center justify-center gap-2 rounded-2xl border border-border-strong px-2 text-center text-sm font-medium text-fg has-checked:border-accent has-checked:bg-accent has-checked:text-on-accent has-focus-visible:ring-2 has-focus-visible:ring-fg">
                <input type="radio" wire:model="{{ $prefix }}.side" value="{{ $key }}" class="peer sr-only" />
                <flux:icon.check class="hidden size-4 shrink-0 peer-checked:block" />
                {{ $label }}
            </label>
        @endforeach
    </div>
    <button type="button" wire:click="$set('{{ $prefix }}.side', null)" class="min-h-11 self-start text-sm text-fg-secondary underline underline-offset-4">
        Effacer
    </button>
    <flux:error name="{{ $prefix }}.side" />
</fieldset>

<fieldset class="flex flex-col gap-3">
    <legend class="mb-3 font-semibold">Symptômes</legend>
    <div class="flex flex-wrap gap-2">
        @foreach (config('migrainia.symptoms') as $key => $label)
            <label class="group flex min-h-11 cursor-pointer items-center gap-2 rounded-full border border-border-strong px-4 text-sm text-fg has-checked:border-accent has-checked:bg-accent has-checked:text-on-accent has-focus-visible:ring-2 has-focus-visible:ring-fg">
                <input type="checkbox" wire:model="{{ $prefix }}.symptoms" value="{{ $key }}" class="peer sr-only" />
                <flux:icon.check class="hidden size-4 peer-checked:block" />
                {{ $label }}
            </label>
        @endforeach
    </div>
    <flux:error name="{{ $prefix }}.symptoms" />
</fieldset>

<flux:input wire:model="{{ $prefix }}.medication" label="Traitement pris" placeholder="Ex. : almotriptan + kétoprofène" description="Plusieurs médicaments : séparez-les par « + » ou une virgule." />

<flux:textarea wire:model="{{ $prefix }}.notes" label="Note" rows="3" placeholder="Ce que vous voulez retenir…" />
