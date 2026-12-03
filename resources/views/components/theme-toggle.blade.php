{{-- Bascule clair / sombre. Par défaut on suit prefers-color-scheme (géré par @fluxAppearance). --}}
<button
    type="button"
    x-data
    x-on:click="$flux.dark = ! $flux.dark"
    x-bind:aria-label="$flux.dark ? 'Passer en mode clair' : 'Passer en mode sombre'"
    {{ $attributes->merge(['class' => 'flex size-11 shrink-0 items-center justify-center rounded-full bg-surface text-fg hover:bg-surface-elevated']) }}
>
    <flux:icon.sun x-show="$flux.dark" class="size-5" />
    <flux:icon.moon x-show="! $flux.dark" x-cloak class="size-5" />
</button>
