<?php

namespace App\Services;

use App\Models\Migraine;
use App\Models\User;
use App\Support\Medications;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class MigraineStats
{
    public function __construct(private MigraineCalendar $calendar) {}

    /**
     * Statistiques sur une période (dates locales de l'utilisateur).
     *
     * @return array{
     *     from: string, to: string, count: int, migraine_days: int,
     *     average_duration_seconds: int|null, total_duration_seconds: int,
     *     average_intensity: float|null,
     *     sides: list<array{key: string, label: string, count: int}>,
     *     top_symptoms: list<array{key: string, label: string, count: int}>,
     *     top_medications: list<array{label: string, count: int}>,
     *     monthly: list<array{month: string, label: string, days: int}>
     * }
     */
    public function summary(User $user, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $tz = $user->displayTimezone();
        $from = $from->setTimezone($tz)->startOfDay();
        $to = $to->setTimezone($tz)->endOfDay();

        // On compte une migraine dans la période où elle a commencé.
        $migraines = $user->migraines()
            ->whereBetween('started_at', [$from->utc(), $to->utc()])
            ->orderBy('started_at')
            ->get();

        $finished = $migraines->whereNotNull('ended_at');
        $withIntensity = $migraines->whereNotNull('intensity');

        $days = [];
        foreach ($migraines as $migraine) {
            foreach ($this->calendar->localDays($migraine, $tz) as $day) {
                if ($day->betweenIncluded($from, $to)) {
                    $days[$day->toDateString()] = true;
                }
            }
        }

        return [
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'count' => $migraines->count(),
            'migraine_days' => count($days),
            'average_duration_seconds' => $finished->isEmpty() ? null : (int) round($finished->avg('duration_seconds')),
            'total_duration_seconds' => (int) $finished->sum('duration_seconds'),
            'average_intensity' => $withIntensity->isEmpty() ? null : round($withIntensity->avg('intensity'), 1),
            'sides' => collect(config('migrainia.sides'))
                ->map(fn (string $label, string $key) => ['key' => $key, 'label' => $label, 'count' => $migraines->where('side', $key)->count()])
                ->filter(fn (array $row) => $row['count'] > 0)
                ->values()->all(),
            'top_symptoms' => $this->top($migraines, 'symptoms', config('migrainia.symptoms')),
            'top_medications' => $this->topMedications($migraines),
            'monthly' => $this->monthly($days, $from, $to),
        ];
    }

    /**
     * Médicaments les plus pris : « Almotriptan + kétoprofène » compte pour les deux,
     * une fois par migraine, en ignorant dose, heure, majuscules et accents.
     *
     * @param  Collection<int, Migraine>  $migraines
     * @return list<array{label: string, count: int}>
     */
    private function topMedications(Collection $migraines, int $limit = 5): array
    {
        $counts = [];
        $spellings = [];
        foreach ($migraines as $migraine) {
            foreach (Medications::names($migraine->medication) as $name) {
                $key = Medications::key($name);
                $counts[$key] = ($counts[$key] ?? 0) + 1;
                $spellings[$key][$name] = ($spellings[$key][$name] ?? 0) + 1;
            }
        }
        arsort($counts);

        return collect($counts)->take($limit)
            // Libellé : l'écriture la plus utilisée ; à égalité, celle avec accents (« Kétoprofène »).
            ->map(fn (int $count, string $key) => [
                'label' => (string) collect($spellings[$key])
                    ->sortByDesc(fn (int $n, string $label) => $n * 2 + ($label !== Str::ascii($label) ? 1 : 0))
                    ->keys()->first(),
                'count' => $count,
            ])
            ->values()->all();
    }

    /**
     * @param  Collection<int, Migraine>  $migraines
     * @param  array<string, string>  $labels
     * @return list<array{key: string, label: string, count: int}>
     */
    private function top(Collection $migraines, string $field, array $labels, int $limit = 5): array
    {
        return $migraines->pluck($field)->filter()->flatten()
            ->countBy()->sortDesc()->take($limit)
            ->map(fn (int $count, string $key) => ['key' => $key, 'label' => $labels[$key] ?? $key, 'count' => $count])
            ->values()->all();
    }

    /**
     * @param  array<string, true>  $days
     * @return list<array{month: string, label: string, days: int}>
     */
    private function monthly(array $days, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $months = [];
        for ($m = $from->startOfMonth(); $m->lte($to); $m = $m->addMonth()) {
            $months[$m->format('Y-m')] = [
                'month' => $m->format('Y-m'),
                'label' => $m->locale('fr')->translatedFormat('M Y'),
                'days' => 0,
            ];
        }
        foreach (array_keys($days) as $date) {
            $key = substr($date, 0, 7);
            if (isset($months[$key])) {
                $months[$key]['days']++;
            }
        }

        return array_values($months);
    }
}
