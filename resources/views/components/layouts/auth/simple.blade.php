<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-dvh bg-bg font-sans text-fg antialiased">
        <div class="flex min-h-dvh flex-col items-center justify-center gap-6 px-6 py-10 pt-safe">
            <div class="flex w-full max-w-sm flex-col gap-8">
                <div class="flex items-center justify-between">
                    <a href="{{ route('home') }}" wire:navigate aria-label="Accueil Migrainia">
                        <x-app-logo />
                    </a>
                    <x-theme-toggle />
                </div>
                <div class="flex flex-col gap-6 rounded-3xl bg-surface p-6">
                    {{ $slot }}
                </div>
                <p class="text-center text-xs text-fg-muted">
                    Migrainia ne pose aucun diagnostic. En cas de douleur inhabituelle ou intense, consultez un médecin ou appelez le 15.
                </p>
            </div>
        </div>
        @fluxScripts
    </body>
</html>
