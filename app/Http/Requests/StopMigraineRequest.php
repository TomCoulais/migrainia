<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Arrêt du chrono : ended_at optionnel (par défaut : maintenant) + détails optionnels. */
class StopMigraineRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('migraine'));
    }

    public function rules(): array
    {
        return [
            'ended_at' => ['nullable', 'date', 'before_or_equal:now'],
            ...MigraineRules::details(),
        ];
    }

    public function attributes(): array
    {
        return MigraineRules::attributes();
    }
}
