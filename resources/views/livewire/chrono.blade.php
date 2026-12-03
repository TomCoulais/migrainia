<div class="flex flex-1 flex-col">
    <div class="flex justify-end pt-4 lg:hidden">
        <x-theme-toggle />
    </div>

    @if ($finished)
        {{-- ── Après l'arrêt : détails facultatifs ─────────────────────────── --}}
        <section class="flex flex-col gap-6 pt-6 lg:mx-auto lg:w-full lg:max-w-2xl lg:pt-10" aria-labelledby="details-title">
            <div class="rounded-3xl bg-surface p-5">
                <p class="flex items-center gap-2 font-medium text-success">
                    <flux:icon.check-circle class="size-5" />
                    Migraine enregistrée
                </p>
                <p class="mt-1 text-fg-secondary">
                    Durée : <span class="font-semibold text-fg">{{ $finishedDuration }}</span>
                    · {{ $finished->started_at->setTimezone($tz)->format('H:i') }}
                    → {{ $finished->ended_at->setTimezone($tz)->format('H:i') }}
                </p>
            </div>

            <div>
                <h2 id="details-title" class="text-xl font-semibold">Quelques détails ?</h2>
                <p class="text-sm text-fg-muted">Tout est facultatif. Vous pourrez compléter plus tard depuis le calendrier.</p>
            </div>

            <form wire:submit="saveDetails" class="flex flex-col gap-6">
                <x-migraine-details-fields />

                <div class="sticky bottom-24 lg:bottom-0 lg:pb-6 grid grid-cols-2 gap-3 bg-bg py-2">
                    <button type="button" wire:click="skipDetails" class="min-h-14 rounded-full bg-surface-elevated text-lg font-semibold text-fg hover:bg-surface">
                        Passer
                    </button>
                    <button type="submit" class="min-h-14 rounded-full bg-accent text-lg font-semibold text-on-accent hover:bg-accent-hover">
                        Enregistrer
                    </button>
                </div>
            </form>

            @if ($askIntensity)
                <x-intensity-prompt :duration="$finishedDuration" />
            @endif
        </section>
    @else
        <div class="flex flex-1 flex-col lg:grid lg:grid-cols-[minmax(0,1fr)_360px] lg:gap-12">
        {{-- ── Chronomètre ─────────────────────────────────────────────────── --}}
        <section
            wire:key="timer-{{ $active?->id ?? 'idle' }}"
            x-data="migraineTimer({{ $active ? $active->started_at->getTimestampMs() : 'null' }}, {{ now()->getTimestampMs() }})"
            class="flex flex-1 flex-col items-center justify-center gap-8 pb-10 text-center lg:min-h-[70vh] lg:rounded-3xl lg:bg-surface lg:px-12 lg:py-16"
            aria-labelledby="chrono-title"
        >
            @if (session('status'))
                <p role="status" class="rounded-full bg-surface px-4 py-2 text-sm text-fg-secondary">{{ session('status') }}</p>
            @endif

            <div class="flex flex-col items-center gap-3">
                <h1 id="chrono-title" class="text-sm font-semibold tracking-[0.2em] text-fg-secondary uppercase">Chronomètre</h1>
                <p class="text-6xl font-light tabular-nums tracking-tight sm:text-7xl lg:text-8xl" aria-hidden="true" x-text="display">00:00:00</p>
                <p class="sr-only" aria-live="off" x-text="'Durée de la migraine : ' + spoken"></p>
                <p class="text-sm text-fg-secondary">Heures · minutes · secondes</p>
            </div>

            @if ($active)
                <p class="text-fg-secondary">
                    Migraine en cours depuis
                    <span class="font-semibold text-fg">{{ $active->started_at->setTimezone($tz)->locale('fr')->isToday() ? $active->started_at->setTimezone($tz)->format('H:i') : $active->started_at->setTimezone($tz)->locale('fr')->translatedFormat('l H:i') }}</span>
                </p>

                @if ($maybeForgotten)
                    <div role="note" class="flex items-start gap-3 rounded-2xl bg-surface p-4 text-left text-sm text-fg-secondary">
                        <flux:icon.information-circle class="size-5 shrink-0 text-info" />
                        <p>Le chrono tourne depuis longtemps. Si la migraine est passée, vous pouvez l'arrêter maintenant et corriger l'heure de fin dans le calendrier.</p>
                    </div>
                @endif

                <div class="flex w-full max-w-md items-center justify-center gap-4">
                    <button
                        type="button"
                        wire:click="$set('confirmingCancel', true)"
                        aria-label="Annuler (démarré par erreur)"
                        class="flex size-16 shrink-0 items-center justify-center rounded-full bg-surface-elevated text-fg hover:bg-surface"
                    >
                        <flux:icon.arrow-uturn-left class="size-6" />
                    </button>
                    <button
                        type="button"
                        wire:click="stop"
                        wire:loading.attr="disabled"
                        class="flex min-h-16 flex-1 items-center justify-center gap-3 rounded-full bg-accent px-8 text-2xl font-semibold text-on-accent hover:bg-accent-hover disabled:opacity-60"
                    >
                        <flux:icon.stop variant="solid" class="size-7" />
                        Arrêter
                    </button>
                </div>
            @else
                <button
                    type="button"
                    wire:click="start"
                    wire:loading.attr="disabled"
                    class="flex min-h-20 w-full max-w-xs items-center justify-center gap-3 rounded-full bg-accent px-8 text-2xl font-semibold text-on-accent hover:bg-accent-hover disabled:opacity-60"
                >
                    <flux:icon.play variant="solid" class="size-8" />
                    Démarrer
                </button>
                <p class="max-w-xs text-sm text-fg-muted">Un appui suffit. Le chrono continue même si l'application est fermée.</p>
            @endif
        </section>

        {{-- ── Sur PC : dernières migraines et mois en cours ─────────────────── --}}
        <aside class="hidden flex-col gap-6 lg:flex" aria-label="Résumé">
            <section class="rounded-3xl border border-border p-5" aria-labelledby="month-summary">
                <h2 id="month-summary" class="text-sm font-semibold tracking-[0.15em] text-fg-secondary uppercase">{{ ucfirst(now($tz)->locale('fr')->translatedFormat('F Y')) }}</h2>
                <dl class="mt-4 grid grid-cols-2 gap-3">
                    <div class="rounded-2xl bg-surface p-4">
                        <dt class="text-sm text-fg-secondary">Migraines</dt>
                        <dd class="text-3xl font-semibold tabular-nums">{{ $monthCount }}</dd>
                    </div>
                    <div class="rounded-2xl bg-surface p-4">
                        <dt class="text-sm text-fg-secondary">Durée moy.</dt>
                        <dd class="text-2xl font-semibold tabular-nums">{{ $monthAverage }}</dd>
                    </div>
                </dl>
            </section>

            <section class="flex flex-col gap-3 rounded-3xl border border-border p-5" aria-labelledby="recent-title">
                <div class="flex items-baseline justify-between">
                    <h2 id="recent-title" class="text-sm font-semibold tracking-[0.15em] text-fg-secondary uppercase">Dernières migraines</h2>
                    <a href="{{ route('calendar') }}" wire:navigate class="text-sm text-fg-secondary hover:text-fg">Calendrier →</a>
                </div>
                @forelse ($recent as $m)
                    @php
                        $mStart = $m->started_at->setTimezone($tz)->locale('fr');
                        $mLevel = $m->intensityLevel();
                    @endphp
                    <a
                        href="{{ route('calendar', ['year' => $mStart->year, 'month' => $mStart->month, 'jour' => $mStart->toDateString()]) }}"
                        wire:navigate
                        class="flex min-h-14 items-center justify-between gap-3 rounded-2xl bg-surface px-4 py-2 hover:bg-surface-elevated"
                    >
                        <span>
                            <span class="block font-medium">{{ ucfirst($mStart->translatedFormat('D j M')) }} · {{ $mStart->format('H:i') }}</span>
                            <span class="block text-sm text-fg-secondary">{{ \App\Support\Duration::human($m->duration_seconds) }}</span>
                        </span>
                        <span @class([
                            'shrink-0 rounded-full px-3 py-1 text-sm font-semibold',
                            'bg-intensity-none text-on-intensity-none' => $mLevel === 'none',
                            'bg-intensity-light text-on-intensity-light' => $mLevel === 'light',
                            'bg-intensity-moderate text-on-intensity-moderate' => $mLevel === 'moderate',
                            'bg-intensity-strong text-on-intensity-strong' => $mLevel === 'strong',
                            'bg-intensity-severe text-on-intensity-severe' => $mLevel === 'severe',
                        ])>{{ $m->intensity !== null ? $m->intensity.'/10' : '—' }}</span>
                    </a>
                @empty
                    <p class="text-sm text-fg-secondary">Aucune migraine enregistrée pour l’instant.</p>
                @endforelse
            </section>
        </aside>
        </div>

        @if ($active && $confirmingCancel)
            <x-confirm-sheet title="Annuler cette migraine ?" confirm="Oui, annuler" cancel="Non, continuer" confirm-action="cancel" cancel-action="dismissCancel" icon="arrow-uturn-left">
                Le chrono a été démarré par erreur ? La migraine en cours sera supprimée et ne sera pas enregistrée.
            </x-confirm-sheet>
        @endif
    @endif
</div>
