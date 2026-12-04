{{-- Navigation latérale des grands écrans (PC). Sur téléphone : <x-bottom-nav />. --}}
@php
    $inApp = request()->fromMigrainiaApp();
    $tabs = [
        ['route' => 'chrono', 'match' => 'chrono', 'label' => 'Chronomètre', 'icon' => 'clock'],
        ['route' => 'calendar', 'match' => 'calendar', 'label' => 'Calendrier', 'icon' => 'calendar-days'],
        ['route' => 'stats', 'match' => 'stats', 'label' => 'Statistiques', 'icon' => 'chart-bar'],
        ['route' => 'settings.profile', 'match' => 'settings.*', 'label' => 'Réglages', 'icon' => 'cog-6-tooth'],
    ];
@endphp

<aside {{ $attributes->merge(['class' => 'fixed inset-y-0 left-0 z-30 w-72 flex-col gap-8 border-r border-border bg-surface px-4 py-6']) }}>
    <a href="{{ route('chrono') }}" wire:navigate class="flex items-center px-3" aria-label="Migrainia, accueil">
        <x-app-logo />
    </a>

    <nav aria-label="Navigation principale">
        <ul class="flex flex-col gap-1">
            @foreach ($tabs as $tab)
                @php
                    $current = request()->routeIs($tab['match']);
                    $external = $inApp && $tab['route'] === 'chrono';
                @endphp
                <li>
                    <a
                        href="{{ $external ? config('migrainia.app_home_url') : route($tab['route']) }}"
                        @if ($external) x-data x-bind:href="'{{ config('migrainia.app_home_url') }}?theme=' + ($flux.appearance || 'system')" @else wire:navigate @endif
                        @if ($current) aria-current="page" @endif
                        class="flex min-h-12 items-center gap-3 rounded-2xl px-3 font-medium {{ $current ? 'bg-accent text-on-accent' : 'text-fg-secondary hover:bg-surface-elevated hover:text-fg' }}"
                    >
                        <flux:icon :name="$tab['icon']" variant="{{ $current ? 'solid' : 'outline' }}" class="size-5" />
                        {{ $tab['label'] }}
                    </a>
                </li>
            @endforeach
        </ul>
    </nav>

    <div class="mt-auto flex flex-col gap-3">
        <button
            type="button"
            x-data
            x-on:click="$flux.dark = ! $flux.dark"
            class="flex min-h-12 items-center gap-3 rounded-2xl px-3 text-fg-secondary hover:bg-surface-elevated hover:text-fg"
        >
            <flux:icon.sun x-show="$flux.dark" class="size-5" />
            <flux:icon.moon x-show="! $flux.dark" x-cloak class="size-5" />
            <span x-text="$flux.dark ? 'Mode clair' : 'Mode sombre'">Mode sombre</span>
        </button>

        <div class="flex items-center gap-3 rounded-2xl bg-bg p-3">
            <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-surface-elevated text-sm font-semibold">
                {{ auth()->user()->initials() }}
            </span>
            <div class="min-w-0 flex-1">
                <p class="truncate text-sm font-semibold">{{ auth()->user()->name }}</p>
                <p class="truncate text-xs text-fg-muted">{{ auth()->user()->email }}</p>
            </div>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="flex size-10 items-center justify-center rounded-full text-fg-secondary hover:bg-surface-elevated hover:text-fg" aria-label="Se déconnecter">
                    <flux:icon.arrow-right-start-on-rectangle class="size-5" />
                </button>
            </form>
        </div>
    </div>
</aside>
