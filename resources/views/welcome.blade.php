<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-dvh bg-bg font-sans text-fg antialiased">
        <div class="mx-auto flex min-h-dvh max-w-md flex-col px-6 pt-safe pb-safe">
            <header class="flex items-center justify-between py-4">
                <x-app-logo />
                <x-theme-toggle />
            </header>

            <main class="flex flex-1 flex-col justify-center gap-8 py-10">
                <div class="flex flex-col gap-4">
                    <h1 class="text-4xl font-semibold tracking-tight">Suivez vos migraines, sans effort.</h1>
                    <p class="text-lg text-fg-secondary">
                        Un appui pour démarrer le chrono au début d’une crise, un appui pour l’arrêter.
                        Chaque migraine rejoint votre calendrier, prête à être montrée à votre médecin.
                    </p>
                </div>

                <ul class="flex flex-col gap-3 text-fg-secondary">
                    <li class="flex items-center gap-3"><flux:icon.clock class="size-5 text-accent" /> Chronomètre utilisable en pleine crise</li>
                    <li class="flex items-center gap-3"><flux:icon.calendar-days class="size-5 text-accent" /> Calendrier et intensité jour par jour</li>
                    <li class="flex items-center gap-3"><flux:icon.chart-bar class="size-5 text-accent" /> Statistiques et rapport PDF</li>
                    <li class="flex items-center gap-3"><flux:icon.lock-closed class="size-5 text-accent" /> Vos données restent privées</li>
                </ul>

                <div class="flex flex-col gap-3">
                    <a href="{{ route('register') }}" wire:navigate class="flex min-h-14 items-center justify-center rounded-full bg-accent text-lg font-semibold text-on-accent hover:bg-accent-hover">
                        Créer un compte
                    </a>
                    <a href="{{ route('login') }}" wire:navigate class="flex min-h-14 items-center justify-center rounded-full bg-surface text-lg font-medium text-fg hover:bg-surface-elevated">
                        Se connecter
                    </a>
                </div>
            </main>

            <footer class="py-4 text-center text-xs text-fg-muted">
                Migrainia ne pose aucun diagnostic et ne remplace pas un avis médical.
            </footer>
        </div>
        @fluxScripts
    </body>
</html>
