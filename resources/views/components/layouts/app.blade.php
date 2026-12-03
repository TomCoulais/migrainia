{{-- Coque mobile : contenu centré + barre d'onglets en bas (cf. maquettes). --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-dvh bg-bg font-sans text-fg antialiased">
        <div class="mx-auto flex min-h-dvh w-full max-w-md flex-col pt-safe">
            <main class="flex flex-1 flex-col px-6 pb-32">
                {{ $slot }}
            </main>
        </div>

        <x-bottom-nav />

        @fluxScripts
    </body>
</html>
