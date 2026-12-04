@php
    $inApp = request()->fromMigrainiaApp();
    $tabs = [
        ['route' => 'chrono', 'match' => 'chrono', 'label' => 'Chrono', 'icon' => 'clock'],
        ['route' => 'calendar', 'match' => 'calendar', 'label' => 'Calendrier', 'icon' => 'calendar-days'],
        ['route' => 'stats', 'match' => 'stats', 'label' => 'Statistiques', 'icon' => 'chart-bar'],
        ['route' => 'settings.profile', 'match' => 'settings.*', 'label' => 'Réglages', 'icon' => 'cog-6-tooth'],
    ];
@endphp

<nav aria-label="Navigation principale" {{ $attributes->merge(['class' => 'fixed inset-x-0 bottom-0 z-30 border-t border-border-strong bg-surface pb-safe']) }}>
    <ul class="mx-auto grid max-w-md grid-cols-4">
        @foreach ($tabs as $tab)
            @php $current = request()->routeIs($tab['match']); @endphp
            <li>
                @php
                    // Dans l'app Android, le chrono est celui embarqué (fonctionne hors-ligne).
                    $external = $inApp && $tab['route'] === 'chrono';
                @endphp
                <a
                    href="{{ $external ? config('migrainia.app_home_url') : route($tab['route']) }}"
                    {{-- Vers le chrono de l'app : on lui transmet le thème choisi ici. --}}
                    @if ($external) x-data x-bind:href="'{{ config('migrainia.app_home_url') }}?theme=' + ($flux.appearance || 'system')" @else wire:navigate @endif
                    @if ($current) aria-current="page" @endif
                    class="flex min-h-16 flex-col items-center justify-center gap-1 pt-2 text-xs font-medium {{ $current ? 'text-fg' : 'text-fg-secondary hover:text-fg' }}"
                >
                    <span class="flex h-8 w-14 items-center justify-center rounded-full {{ $current ? 'bg-accent text-on-accent' : '' }}">
                        <flux:icon :name="$tab['icon']" variant="{{ $current ? 'solid' : 'outline' }}" class="size-5" />
                    </span>
                    {{ $tab['label'] }}
                </a>
            </li>
        @endforeach
    </ul>
</nav>
