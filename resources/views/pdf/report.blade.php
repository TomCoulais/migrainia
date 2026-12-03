@php use App\Support\Duration; @endphp
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>Rapport Migrainia</title>
    <style>
        /* DomPDF ne gère pas les variables CSS : valeurs de la palette Judge Gray (mode clair) recopiées ici. */
        @page { margin: 28px 32px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 10px; color: #2A2019; }
        h1 { font-size: 18px; margin: 0 0 2px; }
        h2 { font-size: 12px; margin: 18px 0 6px; color: #524133; border-bottom: 1px solid #D6CCB5; padding-bottom: 3px; }
        .muted { color: #7F6748; }
        .summary td { padding: 6px 10px; background: #E9E4D9; }
        .summary .value { font-size: 14px; font-weight: bold; }
        table { width: 100%; border-collapse: collapse; }
        .list th { text-align: left; background: #E9E4D9; padding: 4px; font-size: 9px; }
        .list td { padding: 4px; border-bottom: 1px solid #E9E4D9; vertical-align: top; }
        .num { text-align: right; white-space: nowrap; }
        .disclaimer { margin-top: 18px; font-size: 8px; color: #7F6748; }
    </style>
</head>
<body>
    <h1>Suivi des migraines</h1>
    <div class="muted">
        {{ $user->name }} · du {{ $from->locale('fr')->translatedFormat('j F Y') }} au {{ $to->locale('fr')->translatedFormat('j F Y') }}
        · heures en {{ $tz }}
    </div>

    <h2>Résumé</h2>
    <table class="summary">
        <tr>
            <td>Migraines<br><span class="value">{{ $summary['count'] }}</span></td>
            <td>Jours avec migraine<br><span class="value">{{ $summary['migraine_days'] }}</span></td>
            <td>Durée moyenne<br><span class="value">{{ Duration::human($summary['average_duration_seconds']) }}</span></td>
            <td>Intensité moyenne<br><span class="value">{{ $summary['average_intensity'] !== null ? str_replace('.', ',', $summary['average_intensity']).'/10' : '—' }}</span></td>
        </tr>
    </table>

    <table style="margin-top: 8px">
        <tr>
            @foreach (['top_triggers' => 'Déclencheurs fréquents', 'top_symptoms' => 'Symptômes fréquents', 'top_medications' => 'Traitements'] as $key => $title)
                <td style="vertical-align: top; width: 33%">
                    <strong>{{ $title }}</strong><br>
                    @forelse ($summary[$key] as $item)
                        {{ $item['label'] }} ({{ $item['count'] }})<br>
                    @empty
                        <span class="muted">—</span>
                    @endforelse
                </td>
            @endforeach
        </tr>
    </table>

    <h2>Jours avec migraine par mois</h2>
    <table class="list">
        <tr>
            @foreach ($summary['monthly'] as $row)
                <th>{{ ucfirst($row['label']) }}</th>
            @endforeach
        </tr>
        <tr>
            @foreach ($summary['monthly'] as $row)
                <td>{{ $row['days'] }}</td>
            @endforeach
        </tr>
    </table>

    <h2>Détail des migraines</h2>
    @if ($migraines->isEmpty())
        <p class="muted">Aucune migraine sur la période.</p>
    @else
        <table class="list">
            <thead>
                <tr>
                    <th>Début</th>
                    <th>Fin</th>
                    <th class="num">Durée</th>
                    <th class="num">Intensité</th>
                    <th>Symptômes</th>
                    <th>Déclencheurs</th>
                    <th>Traitement</th>
                    <th>Note</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($migraines as $m)
                    <tr>
                        <td>{{ $m->started_at->setTimezone($tz)->format('d/m/Y H:i') }}</td>
                        <td>{{ $m->ended_at ? $m->ended_at->setTimezone($tz)->format('d/m/Y H:i') : 'en cours' }}</td>
                        <td class="num">{{ Duration::human($m->duration_seconds) }}</td>
                        <td class="num">{{ $m->intensity !== null ? $m->intensity.'/10' : '—' }}</td>
                        <td>{{ implode(', ', $m->symptomLabels()) }}</td>
                        <td>{{ implode(', ', $m->triggerLabels()) }}</td>
                        <td>{{ $m->medication }}</td>
                        <td>{{ $m->notes }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <p class="disclaimer">
        Document généré par Migrainia le {{ $generatedAt->locale('fr')->translatedFormat('j F Y à H:i') }} à partir des saisies du patient.
        Ces données sont déclaratives et ne constituent pas un diagnostic.
    </p>
</body>
</html>
