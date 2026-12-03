<?php

namespace App\Livewire;

use App\Services\MigraineStats;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Title('Statistiques')]
class Stats extends Component
{
    public const PERIODS = [
        '1m' => ['label' => '30 jours', 'months' => 1],
        '3m' => ['label' => '3 mois', 'months' => 3],
        '6m' => ['label' => '6 mois', 'months' => 6],
        '12m' => ['label' => '12 mois', 'months' => 12],
    ];

    #[Url(as: 'periode')]
    public string $period = '3m';

    public function setPeriod(string $period): void
    {
        if (array_key_exists($period, self::PERIODS)) {
            $this->period = $period;
        }
    }

    /** Une migraine a changé sur un autre appareil (téléphone, autre onglet) : on réaffiche. */
    #[On('migraines-changed')]
    public function refreshFromOtherDevice(): void
    {
        // Rien à faire : les données sont relues au rendu.
    }

    public function render(MigraineStats $stats)
    {
        $period = self::PERIODS[$this->period] ?? self::PERIODS['3m'];
        $tz = Auth::user()->displayTimezone();
        $to = CarbonImmutable::now($tz);
        $from = $to->subMonthsNoOverflow($period['months'])->addDay();

        return view('livewire.stats', [
            'summary' => $stats->summary(Auth::user(), $from, $to),
            'periods' => self::PERIODS,
            'from' => $from,
            'to' => $to,
        ]);
    }
}
