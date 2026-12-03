@php
    use App\Models\Migraine;
    use App\Support\Duration;

    $levelLabels = [
        'none' => 'Intensité non renseignée',
        'light' => 'Légère (0-3)',
        'moderate' => 'Modérée (4-6)',
        'strong' => 'Forte (7-8)',
        'severe' => 'Sévère (9-10)',
    ];
    // Classes complètes écrites en toutes lettres pour que Tailwind les détecte.
    $levelClasses = [
        'none' => 'bg-intensity-none text-on-intensity-none',
        'light' => 'bg-intensity-light text-on-intensity-light',
        'moderate' => 'bg-intensity-moderate text-on-intensity-moderate',
        'strong' => 'bg-intensity-strong text-on-intensity-strong',
        'severe' => 'bg-intensity-severe text-on-intensity-severe',
    ];
    $dayCount = $this->dayMigraines->count();
@endphp

<div class="flex flex-col">
    <x-page-header title="Calendrier" />

    <div class="lg:grid lg:grid-cols-[minmax(0,1fr)_400px] lg:items-start lg:gap-12">
    <div>
    {{-- ── Année ─────────────────────────────────────────────────────────── --}}
    <div class="flex items-center justify-between">
        <div class="flex items-center gap-1">
            <button type="button" wire:click="previousYear" class="flex size-11 items-center justify-center rounded-full text-fg-secondary hover:bg-surface" aria-label="Année précédente">
                <flux:icon.chevron-left class="size-5" />
            </button>
            <h2 class="min-w-16 text-center text-2xl font-semibold tabular-nums">{{ $year }}</h2>
            <button type="button" wire:click="nextYear" class="flex size-11 items-center justify-center rounded-full text-fg-secondary hover:bg-surface" aria-label="Année suivante">
                <flux:icon.chevron-right class="size-5" />
            </button>
        </div>
        <button type="button" wire:click="$toggle('showYear')" class="min-h-11 px-2 text-sm text-fg-secondary hover:text-fg" aria-expanded="{{ $showYear ? 'true' : 'false' }}" aria-controls="year-view">
            {{ $showYear ? 'Masquer l’année' : 'Vue annuelle' }}
        </button>
    </div>

    {{-- ── Mois (vue annuelle) ───────────────────────────────────────────── --}}
    @if ($showYear)
        <div id="year-view" class="mt-3 grid grid-cols-4 gap-2 2xl:grid-cols-6" role="group" aria-label="Mois de {{ $year }}">
            @foreach ($months as $m => $name)
                @php $count = $this->yearCounts[$m]; @endphp
                <button
                    type="button"
                    wire:click="selectMonth({{ $m }})"
                    aria-pressed="{{ $m === $month ? 'true' : 'false' }}"
                    aria-label="{{ ucfirst($name) }} : {{ $count }} {{ $count > 1 ? 'jours' : 'jour' }} avec migraine"
                    class="relative flex min-h-11 items-center justify-center rounded-full px-1 text-sm {{ $m === $month ? 'bg-accent font-semibold text-on-accent' : 'bg-surface text-fg hover:bg-surface-elevated' }}"
                >
                    {{ ucfirst($name) }}
                    @if ($count > 0)
                        <span class="absolute -top-1 -right-1 flex min-w-5 items-center justify-center rounded-full bg-intensity-moderate px-1 text-[0.7rem] font-semibold text-on-intensity-moderate">{{ $count }}</span>
                    @endif
                </button>
            @endforeach
        </div>
    @endif

    {{-- ── Mois sélectionné ──────────────────────────────────────────────── --}}
    <div class="mt-6 flex items-baseline justify-between">
        <h2 class="text-xl font-semibold">{{ ucfirst($monthName) }} <span class="sr-only">{{ $year }}</span></h2>
        <button type="button" wire:click="goToToday" class="min-h-11 text-sm text-fg-secondary hover:text-fg">
            Aujourd’hui · {{ $today->locale('fr')->translatedFormat('j M') }}
        </button>
    </div>

    <table class="mt-2 w-full table-fixed border-separate border-spacing-y-1 text-center" role="grid" aria-label="{{ ucfirst($monthName) }} {{ $year }}">
        <thead>
            <tr class="text-xs text-fg-secondary">
                @foreach (['L' => 'lundi', 'M' => 'mardi', 'Me' => 'mercredi', 'J' => 'jeudi', 'V' => 'vendredi', 'S' => 'samedi', 'D' => 'dimanche'] as $short => $long)
                    <th scope="col" class="pb-2 font-medium"><abbr title="{{ $long }}" class="no-underline">{{ $short === 'Me' ? 'M' : $short }}</abbr></th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach ($this->weeks as $week)
                <tr>
                    @foreach ($week as $day)
                        <td class="p-0.5">
                            @if ($day)
                                @php
                                    $key = $day->toDateString();
                                    $info = $this->monthDays[$key] ?? null;
                                    $isSelected = $key === $selected;
                                    $isToday = $day->isSameDay($today);
                                    $intensityClass = $info ? $levelClasses[$info['level']] : '';
                                    $label = $day->locale('fr')->translatedFormat('l j F')
                                        .($isToday ? ', aujourd’hui' : '')
                                        .($info !== null ? ', '.$info['count'].' migraine'.($info['count'] > 1 ? 's' : '').', '.$levelLabels[$info['level']] : ', aucune migraine');
                                @endphp
                                <button
                                    type="button"
                                    wire:click="selectDay('{{ $key }}')"
                                    aria-label="{{ $label }}"
                                    aria-pressed="{{ $isSelected ? 'true' : 'false' }}"
                                    @class([
                                        'relative mx-auto flex h-12 w-full max-w-12 flex-col items-center justify-center rounded-full text-sm tabular-nums lg:h-16 lg:max-w-16 lg:text-base',
                                        $intensityClass => (bool) $info,
                                        'bg-accent font-bold text-on-accent' => ! $info && $isSelected,
                                        'text-fg hover:bg-surface' => ! $info && ! $isSelected,
                                        'ring-2 ring-fg ring-offset-2 ring-offset-bg' => $info && $isSelected,
                                        'font-bold underline decoration-2 underline-offset-4' => $isToday && ! $isSelected,
                                    ])
                                >
                                    <span aria-hidden="true">{{ $day->day }}</span>
                                    @if ($info)
                                        {{-- Repère non coloré : intensité max ou point si non renseignée --}}
                                        <span aria-hidden="true" class="text-[0.6rem] leading-none font-semibold">{{ $info['intensity'] ?? '•' }}</span>
                                    @endif
                                </button>
                            @endif
                        </td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>

    {{-- Légende --}}
    <details class="mt-2 text-sm text-fg-secondary">
        <summary class="min-h-11 cursor-pointer py-2">Légende des couleurs</summary>
        <ul class="grid grid-cols-2 gap-2 pb-2 lg:grid-cols-5">
            @foreach ($levelLabels as $level => $text)
                <li class="flex items-center gap-2">
                    <span class="flex size-6 items-center justify-center rounded-full text-[0.6rem] font-semibold {{ $levelClasses[$level] }}">{{ $level === 'none' ? '•' : '' }}</span>
                    {{ $text }}
                </li>
            @endforeach
        </ul>
        <p class="pb-2 text-xs text-fg-muted">Le petit chiffre sous la date indique l’intensité la plus forte du jour.</p>
    </details>

    </div>

    {{-- ── Détail du jour (à droite sur PC) ────────────────────────────────────────────────── --}}
    <section class="mt-4 flex flex-col gap-3 lg:sticky lg:top-6 lg:mt-0 lg:rounded-3xl lg:border lg:border-border lg:p-5" aria-labelledby="day-title" aria-live="polite">
        <div class="flex items-baseline justify-between">
            <h2 id="day-title" class="font-semibold">{{ ucfirst($selectedDay->translatedFormat('l j F')) }}</h2>
            <span class="text-sm text-fg-secondary">{{ $dayCount }} {{ $dayCount > 1 ? 'migraines' : 'migraine' }}</span>
        </div>

        @forelse ($this->dayMigraines as $migraine)
            @php
                $start = $migraine->started_at->setTimezone($tz)->locale('fr');
                $end = $migraine->ended_at?->setTimezone($tz)->locale('fr');
                $level = $migraine->intensityLevel();
                $sameDayEnd = $end && $end->isSameDay($start);
            @endphp
            <article wire:key="migraine-{{ $migraine->id }}" class="flex flex-col gap-3 rounded-2xl bg-surface p-4">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <p class="text-lg font-semibold tabular-nums">
                            {{ $start->isSameDay($selectedDay) ? $start->format('H:i') : $start->translatedFormat('D j, H:i') }}
                            →
                            @if ($end)
                                {{ $sameDayEnd ? $end->format('H:i') : $end->translatedFormat('D j, H:i') }}
                            @else
                                <span class="text-fg-secondary">en cours</span>
                            @endif
                        </p>
                        <p class="text-sm text-fg-secondary">
                            Durée : {{ $migraine->isActive() ? Duration::human($migraine->elapsedSeconds()).' (en cours)' : Duration::human($migraine->duration_seconds) }}
                        </p>
                    </div>
                    <span class="shrink-0 rounded-full px-3 py-1 text-sm font-semibold {{ $levelClasses[$level] }}">
                        {{ $migraine->intensity !== null ? $migraine->intensity.'/10' : '—' }}
                        <span class="sr-only">{{ $levelLabels[$level] }}</span>
                    </span>
                </div>

                @if ($migraine->symptoms || $migraine->triggers)
                    <dl class="flex flex-col gap-2 text-sm">
                        @if ($migraine->symptoms)
                            <div>
                                <dt class="text-fg-muted">Symptômes</dt>
                                <dd class="text-fg">{{ implode(' · ', $migraine->symptomLabels()) }}</dd>
                            </div>
                        @endif
                        @if ($migraine->triggers)
                            <div>
                                <dt class="text-fg-muted">Déclencheurs</dt>
                                <dd class="text-fg">{{ implode(' · ', $migraine->triggerLabels()) }}</dd>
                            </div>
                        @endif
                    </dl>
                @endif

                @if ($migraine->medication)
                    <p class="text-sm"><span class="text-fg-muted">Traitement :</span> {{ $migraine->medication }}</p>
                @endif
                @if ($migraine->notes)
                    <p class="text-sm whitespace-pre-line text-fg-secondary">{{ $migraine->notes }}</p>
                @endif

                <div class="flex gap-2">
                    <button type="button" wire:click="edit({{ $migraine->id }})" class="flex min-h-11 items-center gap-2 rounded-full bg-surface-elevated px-4 text-sm font-medium hover:bg-bg">
                        <flux:icon.pencil-square class="size-4" /> Modifier
                    </button>
                    <button
                        type="button"
                        wire:click="confirmDelete({{ $migraine->id }})"
                        class="flex min-h-11 items-center gap-2 rounded-full px-4 text-sm font-medium text-danger hover:bg-surface-elevated"
                    >
                        <flux:icon.trash class="size-4" /> Supprimer
                    </button>
                </div>
            </article>
        @empty
            <div class="rounded-2xl bg-surface p-4">
                <p class="font-medium">Aucune migraine enregistrée</p>
                <p class="text-sm text-fg-secondary">Vos migraines apparaîtront ici après l’arrêt du chrono.</p>
            </div>
        @endforelse

        <button type="button" wire:click="create" class="flex min-h-12 items-center justify-center gap-2 rounded-full border border-dashed border-border-strong text-sm font-medium text-fg-secondary hover:bg-surface hover:text-fg">
            <flux:icon.plus class="size-4" />
            Ajouter une migraine oubliée
        </button>
    </section>
    </div>

    {{-- ── Confirmation de suppression ──────────────────────────────────── --}}
    @if ($deleting)
        @php
            $dStart = $deleting->started_at->setTimezone($tz)->locale('fr');
            $dEnd = $deleting->ended_at?->setTimezone($tz);
        @endphp
        <x-confirm-sheet title="Supprimer cette migraine ?" confirm="Supprimer" confirm-action="delete" cancel-action="cancelDelete">
            <p class="font-medium text-fg">
                {{ ucfirst($dStart->translatedFormat('l j F')) }}, {{ $dStart->format('H:i') }} → {{ $dEnd ? $dEnd->format('H:i') : 'en cours' }}
                · {{ $deleting->intensity !== null ? $deleting->intensity.'/10' : 'intensité non renseignée' }}
            </p>
            <p class="mt-1">Elle disparaîtra du calendrier et des statistiques. Cette action est définitive.</p>
        </x-confirm-sheet>
    @endif

    {{-- ── Éditeur (ajout manuel / modification) ─────────────────────────── --}}
    <flux:modal name="migraine-editor" class="w-full max-w-md">
        <form wire:submit="save" class="flex flex-col gap-6">
            <flux:heading size="lg">{{ $editingId ? 'Modifier la migraine' : 'Ajouter une migraine' }}</flux:heading>

            <div class="grid gap-4">
                <flux:input type="datetime-local" wire:model="form.started_at" label="Début" :max="now($tz)->format('Y-m-d\TH:i')" required />
                <flux:input
                    type="datetime-local"
                    wire:model="form.ended_at"
                    label="Fin"
                    :description="$editing?->isActive() ? 'Laissez vide si la migraine est toujours en cours.' : null"
                    :max="now($tz)->format('Y-m-d\TH:i')"
                    :required="! $editing?->isActive()"
                />
            </div>

            <x-migraine-details-fields />

            <div class="flex gap-3">
                <flux:modal.close>
                    <flux:button variant="ghost" class="min-h-12">Annuler</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary" class="min-h-12 flex-1">Enregistrer</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
