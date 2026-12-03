@php
    use App\Support\Duration;

    $monthlyMax = max(1, collect($summary['monthly'])->max('days'));
    $cards = [
        ['label' => 'Migraines', 'value' => $summary['count'], 'hint' => 'sur la période'],
        ['label' => 'Jours avec migraine', 'value' => $summary['migraine_days'], 'hint' => 'jours touchés'],
        ['label' => 'Durée moyenne', 'value' => Duration::human($summary['average_duration_seconds']), 'hint' => 'par migraine'],
        ['label' => 'Intensité moyenne', 'value' => $summary['average_intensity'] !== null ? str_replace('.', ',', $summary['average_intensity']).'/10' : '—', 'hint' => 'quand renseignée'],
    ];
@endphp

<div class="flex flex-col gap-6">
    <x-page-header title="Statistiques" />

    <div class="grid grid-cols-4 gap-2 lg:max-w-xl" role="group" aria-label="Période">
        @foreach ($periods as $key => $p)
            <button
                type="button"
                wire:click="setPeriod('{{ $key }}')"
                aria-pressed="{{ $period === $key ? 'true' : 'false' }}"
                class="min-h-11 rounded-full text-sm {{ $period === $key ? 'bg-accent font-semibold text-on-accent' : 'bg-surface text-fg hover:bg-surface-elevated' }}"
            >
                {{ $p['label'] }}
            </button>
        @endforeach
    </div>

    <p class="-mt-3 text-sm text-fg-muted">
        Du {{ $from->locale('fr')->translatedFormat('j F Y') }} au {{ $to->locale('fr')->translatedFormat('j F Y') }}
    </p>

    @if ($summary['count'] === 0)
        <div class="rounded-2xl bg-surface p-5">
            <p class="font-medium">Pas encore de données sur cette période</p>
            <p class="text-sm text-fg-secondary">Les statistiques se construiront au fil des migraines enregistrées.</p>
        </div>
    @else
        <dl class="grid grid-cols-2 gap-3 lg:grid-cols-4">
            @foreach ($cards as $card)
                <div class="flex flex-col gap-1 rounded-2xl bg-surface p-4">
                    <dt class="text-sm text-fg-secondary">{{ $card['label'] }}</dt>
                    <dd class="text-3xl font-semibold tabular-nums">{{ $card['value'] }}</dd>
                    <dd class="text-xs text-fg-muted">{{ $card['hint'] }}</dd>
                </div>
            @endforeach
        </dl>

        <div class="grid gap-6 lg:grid-cols-2 lg:items-start">
        <section class="rounded-2xl bg-surface p-4 lg:row-span-3" aria-labelledby="monthly-title">
            <h2 id="monthly-title" class="mb-4 font-semibold">Jours avec migraine par mois</h2>
            <ul class="flex flex-col gap-2">
                @foreach ($summary['monthly'] as $row)
                    <li class="grid grid-cols-[5.5rem_1fr_2rem] items-center gap-3 text-sm">
                        <span class="whitespace-nowrap text-fg-secondary">{{ ucfirst($row['label']) }}</span>
                        <span class="h-3 overflow-hidden rounded-full bg-surface-elevated" aria-hidden="true">
                            <span class="block h-full rounded-full bg-accent" style="width: {{ round($row['days'] / $monthlyMax * 100) }}%"></span>
                        </span>
                        <span class="text-right font-semibold tabular-nums">{{ $row['days'] }}</span>
                    </li>
                @endforeach
            </ul>
        </section>

        @foreach (['top_triggers' => 'Déclencheurs fréquents', 'top_symptoms' => 'Symptômes fréquents', 'top_medications' => 'Traitements les plus pris'] as $key => $title)
            @if ($summary[$key])
                @php $max = max(1, collect($summary[$key])->max('count')); @endphp
                <section class="rounded-2xl bg-surface p-4">
                    <h2 class="mb-4 font-semibold">{{ $title }}</h2>
                    <ul class="flex flex-col gap-3">
                        @foreach ($summary[$key] as $item)
                            <li class="flex flex-col gap-1 text-sm">
                                <span class="flex justify-between">
                                    <span>{{ $item['label'] }}</span>
                                    <span class="font-semibold tabular-nums">{{ $item['count'] }} ×</span>
                                </span>
                                <span class="h-2 overflow-hidden rounded-full bg-surface-elevated" aria-hidden="true">
                                    <span class="block h-full rounded-full bg-accent" style="width: {{ round($item['count'] / $max * 100) }}%"></span>
                                </span>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif
        @endforeach
        </div>
    @endif

    <a
        href="{{ route('export.pdf', ['from' => $from->toDateString(), 'to' => $to->toDateString()]) }}"
        class="flex min-h-14 items-center justify-center gap-2 rounded-full bg-accent text-lg lg:self-start lg:px-8 font-semibold text-on-accent hover:bg-accent-hover"
    >
        <flux:icon.document-arrow-down class="size-6" />
        Rapport PDF pour le médecin
    </a>

    <p class="text-xs text-fg-muted">
        Ces chiffres servent à suivre vos migraines et à en parler avec un professionnel de santé. Migrainia ne pose aucun diagnostic.
    </p>
</div>
