@php
    $tabs = [
        'settings.profile' => 'Profil',
        'settings.password' => 'Mot de passe',
        'settings.appearance' => 'Apparence',
        'settings.data' => 'Mes données',
    ];
@endphp

<div class="flex flex-col gap-6 lg:max-w-3xl">
    <nav aria-label="Sections des réglages" class="-mx-6 overflow-x-auto px-6 lg:mx-0 lg:px-0">
        <ul class="flex gap-2">
            @foreach ($tabs as $route => $label)
                @php $current = request()->routeIs($route); @endphp
                <li>
                    <a
                        href="{{ route($route) }}"
                        wire:navigate
                        @if ($current) aria-current="page" @endif
                        class="flex min-h-11 items-center rounded-full px-4 text-sm whitespace-nowrap {{ $current ? 'bg-accent font-semibold text-on-accent' : 'bg-surface text-fg hover:bg-surface-elevated' }}"
                    >{{ $label }}</a>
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
