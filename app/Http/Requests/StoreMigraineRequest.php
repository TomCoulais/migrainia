<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Ajout manuel d'une migraine oubliée : début ET fin obligatoires. */
class StoreMigraineRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // la route est déjà protégée par auth:sanctum
    }

    public function rules(): array
    {
        return [
            'started_at' => ['required', 'date', 'before_or_equal:now'],
            'ended_at' => ['required', 'date', 'after:started_at', 'before_or_equal:now'],
            ...MigraineRules::details(),
        ];
    }

    public function attributes(): array
    {
        return MigraineRules::attributes();
    }
}
