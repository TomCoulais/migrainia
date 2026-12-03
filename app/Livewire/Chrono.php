<?php

namespace App\Livewire;

use App\Livewire\Forms\MigraineForm;
use App\Models\Migraine;
use App\Services\MigraineTimer;
use App\Support\Duration;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Écran d'accueil : le chronomètre de migraine.
 * Démarrer = 1 tap. Arrêter = enregistrement + écran rapide de détails (facultatif).
 */
#[Title('Chronomètre')]
class Chrono extends Component
{
    /** Migraine qui vient d'être arrêtée : on propose d'ajouter des détails. */
    public ?int $finishedId = null;

    /** Pop-up d'intensité ouverte juste après l'arrêt. */
    public bool $askIntensity = false;

    /** Pop-up de confirmation de l'annulation du chrono. */
    public bool $confirmingCancel = false;

    public MigraineForm $form;

    protected MigraineTimer $timer;

    public function boot(MigraineTimer $timer): void
    {
        $this->timer = $timer;
    }

    public function mount(): void
    {
        // Dans l'app Android, le chrono de référence est celui embarqué (hors-ligne).
        if (request()->fromMigrainiaApp()) {
            $this->redirect(config('migrainia.app_home_url'));
        }
    }

    #[Computed]
    public function active(): ?Migraine
    {
        return Auth::user()->migraines()->active()->first();
    }

    #[Computed]
    public function finished(): ?Migraine
    {
        return $this->finishedId ? Auth::user()->migraines()->find($this->finishedId) : null;
    }

    public function start(): void
    {
        $this->finishedId = null;
        $this->timer->start(Auth::user());
        unset($this->active);
    }

    public function stop(): void
    {
        $migraine = $this->active;
        if (! $migraine) {
            return;
        }

        $this->authorize('update', $migraine);
        $this->timer->stop($migraine);

        $this->form->reset();
        $this->form->resetValidation();
        $this->finishedId = $migraine->id;
        $this->askIntensity = true;
        unset($this->active, $this->finished);
    }

    /** Intensité choisie dans la pop-up : enregistrée immédiatement. */
    public function pickIntensity(int $value): void
    {
        $migraine = $this->finished;
        if (! $migraine || $value < 0 || $value > 10) {
            $this->askIntensity = false;

            return;
        }

        $this->authorize('update', $migraine);
        $migraine->update(['intensity' => $value]);
        $this->form->intensity = $value;
        $this->askIntensity = false;
    }

    public function skipIntensity(): void
    {
        $this->askIntensity = false;
    }

    /** Annule un démarrage par erreur (après confirmation). */
    public function cancel(): void
    {
        $this->confirmingCancel = false;
        if ($migraine = $this->active) {
            $this->authorize('delete', $migraine);
            $this->timer->cancel($migraine);
        }
        unset($this->active);
    }

    public function dismissCancel(): void
    {
        $this->confirmingCancel = false;
    }

    public function saveDetails(): void
    {
        $migraine = $this->finished;
        if (! $migraine) {
            $this->finishedId = null;

            return;
        }

        $this->authorize('update', $migraine);
        $migraine->update($this->form->details());

        $this->finishedId = null;
        session()->flash('status', 'Détails enregistrés. Prenez soin de vous.');
    }

    public function skipDetails(): void
    {
        $this->finishedId = null;
        session()->flash('status', 'Migraine enregistrée dans le calendrier.');
    }

    /** Une migraine a changé sur un autre appareil (téléphone, autre onglet) : on réaffiche. */
    #[On('migraines-changed')]
    public function refreshFromOtherDevice(): void
    {
        // Rien à faire : les données sont relues au rendu.
    }

    public function render()
    {
        $active = $this->active;
        $tz = Auth::user()->displayTimezone();
        $monthStart = now($tz)->startOfMonth()->utc();
        $month = Auth::user()->migraines()->whereNotNull('ended_at')->where('started_at', '>=', $monthStart);
        $forgottenAfter = config('migrainia.forgotten_stop_hours') * 3600;

        return view('livewire.chrono', [
            'active' => $active,
            'finished' => $this->finished,
            'tz' => $tz,
            // Panneau « résumé » affiché à droite sur PC.
            'recent' => Auth::user()->migraines()->whereNotNull('ended_at')->latest('started_at')->limit(5)->get(),
            'monthCount' => (clone $month)->count(),
            'monthAverage' => Duration::human(($avg = (clone $month)->avg('duration_seconds')) !== null ? (int) round($avg) : null),
            'maybeForgotten' => $active && $active->elapsedSeconds() >= $forgottenAfter,
            'finishedDuration' => Duration::human($this->finished?->duration_seconds),
        ]);
    }
}
