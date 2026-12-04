<?php

use Livewire\Volt\Component;

new class extends Component {
    //
}; ?>

<div class="flex flex-col">
    @include('partials.settings-heading')

    <x-settings.layout heading="Apparence" subheading="Le mode sombre limite la lumière pendant une crise">
        {{-- 3 choix qui se partagent la largeur (jamais de défilement, même sur petit écran). --}}
        <div x-data class="grid grid-cols-3 gap-2" role="radiogroup" aria-label="Thème">
            @foreach (['light' => ['Clair', 'sun'], 'dark' => ['Sombre', 'moon'], 'system' => ['Système', 'computer-desktop']] as $value => [$label, $icon])
                <button
                    type="button"
                    role="radio"
                    x-on:click="$flux.appearance = '{{ $value }}'"
                    x-bind:aria-checked="($flux.appearance || 'system') === '{{ $value }}' ? 'true' : 'false'"
                    x-bind:class="($flux.appearance || 'system') === '{{ $value }}' ? 'bg-accent font-semibold text-on-accent' : 'bg-surface text-fg hover:bg-surface-elevated'"
                    class="flex min-h-16 flex-col items-center justify-center gap-1 rounded-2xl px-2 text-sm"
                >
                    <flux:icon :name="$icon" class="size-5" />
                    {{ $label }}
                </button>
            @endforeach
        </div>
    </x-settings.layout>
</div>
