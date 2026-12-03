<?php

namespace App\Services;

use App\Models\Migraine;
use App\Models\User;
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
            'top_medications' => $migraines->pluck('medication')->filter()
                ->map(fn (string $m) => trim($m))
                ->countBy(fn (string $m) => mb_strtolower($m))
                ->sortDesc()->take(5)
                ->map(fn (int $count, string $label) => ['label' => Str::ucfirst($label), 'count' => $count])
                ->values()->all(),
            'monthly' => $this->monthly($days, $from, $to),
        ];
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
