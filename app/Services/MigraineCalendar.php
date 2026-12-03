<?php

namespace App\Services;

use App\Models\Migraine;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Projette les migraines (stockées en UTC) sur les jours du calendrier,
 * dans le fuseau de l'utilisateur. Une migraine à cheval sur minuit
 * apparaît sur chaque jour concerné.
 */
class MigraineCalendar
{
    /**
     * Résumé de chaque jour du mois qui contient au moins une migraine.
     *
     * @return array<string, array{count: int, intensity: int|null, level: string}> clé = 'Y-m-d'
     */
    public function month(User $user, int $year, int $month): array
    {
        $tz = $user->displayTimezone();
        $from = CarbonImmutable::create($year, $month, 1, 0, 0, 0, $tz);
        $to = $from->endOfMonth();

        $days = [];
        foreach ($this->between($user, $from, $to) as $migraine) {
            foreach ($this->localDays($migraine, $tz) as $day) {
                if ($day->lt($from->startOfDay()) || $day->gt($to)) {
                    continue;
                }
                $key = $day->toDateString();
                $days[$key] ??= ['count' => 0, 'intensity' => null];
                $days[$key]['count']++;
                if ($migraine->intensity !== null) {
                    $days[$key]['intensity'] = max($days[$key]['intensity'] ?? 0, $migraine->intensity);
                }
            }
        }

        foreach ($days as &$day) {
            $day['level'] = Migraine::levelFor($day['intensity']);
        }

        return $days;
    }

    /**
     * Nombre de jours avec migraine pour chaque mois de l'année.
     *
     * @return array<int, int> clé = numéro du mois (1-12)
     */
    public function year(User $user, int $year): array
    {
        $tz = $user->displayTimezone();
        $from = CarbonImmutable::create($year, 1, 1, 0, 0, 0, $tz);
        $to = $from->endOfYear();

        $daysWithMigraine = [];
        foreach ($this->between($user, $from, $to) as $migraine) {
            foreach ($this->localDays($migraine, $tz) as $day) {
                if ($day->year === $year) {
                    $daysWithMigraine[$day->toDateString()] = $day->month;
                }
            }
        }

        $counts = array_fill(1, 12, 0);
        foreach ($daysWithMigraine as $month) {
            $counts[$month]++;
        }

        return $counts;
    }

    /**
     * Migraines qui touchent un jour donné (date locale 'Y-m-d').
     *
     * @return Collection<int, Migraine>
     */
    public function day(User $user, string $date): Collection
    {
        $tz = $user->displayTimezone();
        $day = CarbonImmutable::parse($date, $tz)->startOfDay();

        return $this->between($user, $day, $day->endOfDay());
    }

    /**
     * Migraines qui chevauchent [from, to] (dates locales), triées par début.
     *
     * @return Collection<int, Migraine>
     */
    public function between(User $user, CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return $user->migraines()
            ->overlapping($from->utc(), $to->utc())
            ->orderBy('started_at')
            ->get();
    }

    /**
     * Jours locaux couverts par une migraine.
     *
     * @return list<CarbonImmutable>
     */
    public function localDays(Migraine $migraine, string $tz): array
    {
        $start = $migraine->started_at->setTimezone($tz);
        $end = ($migraine->ended_at ?? CarbonImmutable::now())->setTimezone($tz);

        // Une migraine finie pile à minuit ne « déborde » pas sur le lendemain.
        if ($end->gt($start) && $end->format('H:i:s') === '00:00:00') {
            $end = $end->subSecond();
        }

        $days = [];
        for ($day = $start->startOfDay(); $day->lte($end); $day = $day->addDay()) {
            $days[] = $day;
        }

        return $days;
    }
}
