{{--
    Coque de l'application.
    - Téléphone (et app Android) : une colonne + barre d'onglets en bas (cf. maquettes).
    - PC (≥ 1024 px) : navigation latérale + contenu large.
--}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
        {{-- Actualisation automatique entre appareils (resources/js/app.js) --}}
        <meta name="migraines-version-url" content="{{ route('migraines.version') }}" />
    </head>
    <body class="min-h-dvh bg-bg font-sans text-fg antialiased">
        <x-sidebar-nav class="hidden lg:flex" />

        <div class="lg:pl-72">
            <div class="mx-auto flex min-h-dvh w-full max-w-md flex-col pt-safe lg:max-w-6xl lg:pt-6">
                <main class="flex flex-1 flex-col px-6 pb-32 lg:px-10 lg:pb-12">
                    {{ $slot }}
                </main>
            </div>
        </div>

        <x-bottom-nav class="lg:hidden" />

        @fluxScripts
    </body>
</html>
