<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

/**
 * Règles de validation partagées entre les Form Requests (API)
 * et les formulaires Livewire, pour ne les écrire qu'une fois.
 */
final class MigraineRules
{
    /** @return array<string, mixed> */
    public static function details(): array
    {
        return [
            'intensity' => ['nullable', 'integer', 'between:0,10'],
            'symptoms' => ['nullable', 'array'],
            'symptoms.*' => ['string', Rule::in(array_keys(config('migrainia.symptoms')))],
            'triggers' => ['nullable', 'array'],
            'triggers.*' => ['string', Rule::in(array_keys(config('migrainia.triggers')))],
            'medication' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /** @return array<string, string> */
    public static function attributes(): array
    {
        return [
            'started_at' => 'début',
            'ended_at' => 'fin',
            'intensity' => 'intensité',
            'symptoms' => 'symptômes',
            'triggers' => 'déclencheurs',
            'medication' => 'traitement',
            'notes' => 'note',
        ];
    }
}
