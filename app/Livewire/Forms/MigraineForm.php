<?php

namespace App\Livewire\Forms;

use App\Http\Requests\MigraineRules;
use App\Models\Migraine;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use Livewire\Form;

/**
 * Formulaire Livewire d'une migraine (équivalent d'un FormType Symfony).
 * Les dates sont saisies dans le fuseau de l'utilisateur, converties en UTC à l'enregistrement.
 */
class MigraineForm extends Form
{
    public const INPUT_FORMAT = 'Y-m-d\TH:i';

    public string $started_at = '';

    public string $ended_at = '';

    public ?int $intensity = null;

    /** @var list<string> */
    public array $symptoms = [];

    /** Côté touché : left / right / both (null = non renseigné). */
    public ?string $side = null;

    public string $medication = '';

    public string $notes = '';

    public function fillFrom(Migraine $migraine, string $tz): void
    {
        $this->started_at = $migraine->started_at->setTimezone($tz)->format(self::INPUT_FORMAT);
        $this->ended_at = $migraine->ended_at?->setTimezone($tz)->format(self::INPUT_FORMAT) ?? '';
        $this->intensity = $migraine->intensity;
        $this->symptoms = $migraine->symptoms ?? [];
        $this->side = $migraine->side;
        $this->medication = $migraine->medication ?? '';
        $this->notes = $migraine->notes ?? '';
        $this->resetValidation();
    }

    /** Préremplit une migraine oubliée sur un jour donné (début 9 h, fin 12 h, sans dépasser maintenant). */
    public function prefillForDay(string $date, string $tz): void
    {
        $this->reset();
        $start = CarbonImmutable::parse($date, $tz)->setTime(9, 0);
        $now = CarbonImmutable::now($tz)->startOfMinute();
        if ($start->gt($now)) {
            $start = $now->subHour();
        }
        $end = $start->addHours(3)->min($now);

        $this->started_at = $start->format(self::INPUT_FORMAT);
        $this->ended_at = $end->format(self::INPUT_FORMAT);
        $this->resetValidation();
    }

    /**
     * Valide uniquement les détails (écran rapide après l'arrêt du chrono).
     *
     * @return array<string, mixed>
     */
    public function details(): array
    {
        $this->medication = trim($this->medication);
        $this->notes = trim($this->notes);

        $data = $this->validate(MigraineRules::details(), [], MigraineRules::attributes());

        return $this->normalize($data);
    }

    /**
     * Valide le formulaire complet (ajout / modification depuis le calendrier).
     *
     * @return array<string, mixed>
     */
    public function attributesFor(string $tz, bool $endRequired): array
    {
        $this->medication = trim($this->medication);
        $this->notes = trim($this->notes);

        $data = $this->validate([
            'started_at' => ['required', 'date_format:'.self::INPUT_FORMAT],
            'ended_at' => [$endRequired ? 'required' : 'nullable', 'date_format:'.self::INPUT_FORMAT, 'after:started_at'],
            ...MigraineRules::details(),
        ], [
            'ended_at.after' => 'La fin doit être après le début.',
        ], MigraineRules::attributes());

        $now = CarbonImmutable::now();
        $start = CarbonImmutable::createFromFormat(self::INPUT_FORMAT, $data['started_at'], $tz)->utc();
        $end = $data['ended_at'] ? CarbonImmutable::createFromFormat(self::INPUT_FORMAT, $data['ended_at'], $tz)->utc() : null;

        if ($start->gt($now)) {
            $this->addError('started_at', 'Le début ne peut pas être dans le futur.');
        }
        if ($end?->gt($now->endOfMinute())) {
            $this->addError('ended_at', 'La fin ne peut pas être dans le futur.');
        }
        if ($this->getComponent()->getErrorBag()->isNotEmpty()) {
            throw ValidationException::withMessages(
                $this->getComponent()->getErrorBag()->toArray()
            );
        }

        return [
            ...$this->normalize($data),
            'started_at' => $start,
            'ended_at' => $end?->min($now),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function normalize(array $data): array
    {
        return [
            'intensity' => $data['intensity'] ?? null,
            'symptoms' => array_values($data['symptoms'] ?? []) ?: null,
            'side' => ($data['side'] ?? null) ?: null,
            'medication' => ($data['medication'] ?? '') ?: null,
            'notes' => ($data['notes'] ?? '') ?: null,
        ];
    }
}
