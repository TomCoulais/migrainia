<?php

namespace App\Livewire;

use App\Livewire\Forms\MigraineForm;
use App\Models\Migraine;
use App\Services\MigraineCalendar;
use Carbon\CarbonImmutable;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Title('Calendrier')]
class Calendar extends Component
{
    #[Url]
    public int $year;

    #[Url]
    public int $month;

    /** Jour sélectionné (date locale Y-m-d). */
    #[Url(as: 'jour')]
    public string $selected = '';

    public bool $showYear = true;

    /** null = ajout manuel, sinon id de la migraine modifiée. */
    public ?int $editingId = null;

    public MigraineForm $form;

    /** Migraine dont on demande confirmation de suppression. */
    public ?int $deletingId = null;

    protected MigraineCalendar $calendar;

    public function boot(MigraineCalendar $calendar): void
    {
        $this->calendar = $calendar;
    }

    public function mount(): void
    {
        $today = $this->today();
        $this->year ??= $today->year;
        $this->month ??= $today->month;

        if (! $this->isValidDate($this->selected)) {
            $this->selected = $today->toDateString();
        }
        $this->month = max(1, min(12, $this->month));
    }

    // ─── Navigation ─────────────────────────────────────────────────────────

    public function previousYear(): void
    {
        $this->year--;
    }

    public function nextYear(): void
    {
        $this->year++;
    }

    public function selectMonth(int $month): void
    {
        $this->month = max(1, min(12, $month));
    }

    public function selectDay(string $date): void
    {
        if ($this->isValidDate($date)) {
            $this->selected = $date;
        }
    }

    public function goToToday(): void
    {
        $today = $this->today();
        $this->year = $today->year;
        $this->month = $today->month;
        $this->selected = $today->toDateString();
    }

    // ─── Ajout / modification / suppression ─────────────────────────────────

    public function create(): void
    {
        $this->editingId = null;
        $this->form->prefillForDay($this->selected, $this->tz());
        Flux::modal('migraine-editor')->show();
    }

    public function edit(int $id): void
    {
        $migraine = $this->findOwned($id);
        $this->editingId = $migraine->id;
        $this->form->fillFrom($migraine, $this->tz());
        Flux::modal('migraine-editor')->show();
    }

    public function save(): void
    {
        $migraine = $this->editingId ? $this->findOwned($this->editingId) : null;
        // Seule la migraine en cours peut rester sans heure de fin.
        $endRequired = ! $migraine?->isActive();

        $data = $this->form->attributesFor($this->tz(), $endRequired);

        if ($migraine) {
            $this->authorize('update', $migraine);
            $migraine->update($data);
        } else {
            $migraine = Auth::user()->migraines()->create($data);
        }

        // On affiche le jour où commence la migraine enregistrée.
        $start = $migraine->started_at->setTimezone($this->tz());
        $this->year = $start->year;
        $this->month = $start->month;
        $this->selected = $start->toDateString();

        Flux::modal('migraine-editor')->close();
        $this->editingId = null;
        unset($this->monthDays, $this->yearCounts, $this->dayMigraines);
    }

    /** Ouvre la pop-up de confirmation. */
    public function confirmDelete(int $id): void
    {
        $this->deletingId = $this->findOwned($id)->id;
    }

    public function cancelDelete(): void
    {
        $this->deletingId = null;
    }

    public function delete(): void
    {
        if (! $this->deletingId) {
            return;
        }

        $migraine = $this->findOwned($this->deletingId);
        $this->authorize('delete', $migraine);
        $migraine->delete();

        $this->deletingId = null;
        unset($this->monthDays, $this->yearCounts, $this->dayMigraines);
    }

    // ─── Données ────────────────────────────────────────────────────────────

    /** @return array<string, array{count: int, intensity: int|null, level: string}> */
    #[Computed]
    public function monthDays(): array
    {
        return $this->calendar->month(Auth::user(), $this->year, $this->month);
    }

    /** @return array<int, int> */
    #[Computed]
    public function yearCounts(): array
    {
        return $this->calendar->year(Auth::user(), $this->year);
    }

    #[Computed]
    public function dayMigraines()
    {
        return $this->calendar->day(Auth::user(), $this->selected);
    }

    /**
     * Semaines du mois (lundi → dimanche), null pour les cases vides.
     *
     * @return list<list<CarbonImmutable|null>>
     */
    #[Computed]
    public function weeks(): array
    {
        $first = CarbonImmutable::create($this->year, $this->month, 1, 0, 0, 0, $this->tz());
        $cells = array_fill(0, $first->dayOfWeekIso - 1, null);
        for ($day = $first; $day->month === $this->month; $day = $day->addDay()) {
            $cells[] = $day;
        }
        while (count($cells) % 7 !== 0) {
            $cells[] = null;
        }

        return array_chunk($cells, 7);
    }

    /** Une migraine a changé sur un autre appareil (téléphone, autre onglet) : on réaffiche. */
    #[On('migraines-changed')]
    public function refreshFromOtherDevice(): void
    {
        // Rien à faire : les données sont relues au rendu.
    }

    public function render()
    {
        return view('livewire.calendar', [
            'tz' => $this->tz(),
            'today' => $this->today(),
            'selectedDay' => CarbonImmutable::parse($this->selected, $this->tz())->locale('fr'),
            'monthName' => CarbonImmutable::create($this->year, $this->month, 1)->locale('fr')->monthName,
            'months' => collect(range(1, 12))->mapWithKeys(fn (int $m) => [$m => CarbonImmutable::create(2000, $m, 1)->locale('fr')->monthName]),
            'editing' => $this->editingId ? Auth::user()->migraines()->find($this->editingId) : null,
            'deleting' => $this->deletingId ? Auth::user()->migraines()->find($this->deletingId) : null,
        ]);
    }

    // ─── Utilitaires ────────────────────────────────────────────────────────

    private function tz(): string
    {
        return Auth::user()->displayTimezone();
    }

    private function today(): CarbonImmutable
    {
        return CarbonImmutable::now($this->tz());
    }

    private function findOwned(int $id): Migraine
    {
        $migraine = Migraine::findOrFail($id);
        $this->authorize('update', $migraine);

        return $migraine;
    }

    private function isValidDate(string $date): bool
    {
        return (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) && checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4));
    }
}
