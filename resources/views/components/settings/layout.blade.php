@php
    $tabs = [
        'settings.profile' => ['Profil', 'user'],
        'settings.password' => ['Mot de passe', 'key'],
        'settings.appearance' => ['Apparence', 'swatch'],
        'settings.data' => ['Mes données', 'circle-stack'],
    ];
@endphp

<div class="flex flex-col gap-6 lg:max-w-3xl">
    {{-- Tous les réglages visibles d'un coup : grille 2 × 2 sur téléphone, une ligne sur grand écran. --}}
    <nav aria-label="Sections des réglages">
        <ul class="grid grid-cols-2 gap-2 sm:grid-cols-4">
            @foreach ($tabs as $route => [$label, $icon])
                @php $current = request()->routeIs($route); @endphp
                <li>
                    <a
                        href="{{ route($route) }}"
                        wire:navigate
                        @if ($current) aria-current="page" @endif
                        class="flex min-h-12 items-center justify-center gap-2 rounded-2xl px-3 text-center text-sm {{ $current ? 'bg-accent font-semibold text-on-accent' : 'bg-surface text-fg hover:bg-surface-elevated' }}"
                    >
                        <flux:icon :name="$icon" variant="{{ $current ? 'solid' : 'outline' }}" class="size-5 shrink-0" />
                        {{ $label }}
                    </a>
                </li>
            @endforeach
        </ul>
    </nav>

    <div class="flex flex-col gap-1">
        <h2 class="text-xl font-semibold">{{ $heading ?? '' }}</h2>
        <p class="text-sm text-fg-secondary">{{ $subheading ?? '' }}</p>
    </div>

    <div class="w-full">
        {{ $slot }}
    </div>

    <form method="POST" action="{{ route('logout') }}" class="border-t border-border pt-6">
        @csrf
        <button type="submit" class="flex min-h-12 w-full items-center justify-center gap-2 rounded-full bg-surface text-fg hover:bg-surface-elevated">
            <flux:icon.arrow-right-start-on-rectangle class="size-5" />
            Se déconnecter
        </button>
    </form>
</div>
