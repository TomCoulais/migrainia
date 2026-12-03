<?php

namespace App\Http\Requests;

use App\Models\Migraine;
use Illuminate\Foundation\Http\FormRequest;

class UpdateMigraineRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('migraine'));
    }

    public function rules(): array
    {
        /** @var Migraine $migraine */
        $migraine = $this->route('migraine');

        return [
            'started_at' => ['sometimes', 'required', 'date', 'before_or_equal:now'],
            // Seule la migraine en cours peut rester sans fin.
            'ended_at' => [
                'sometimes',
                $migraine->isActive() ? 'nullable' : 'required',
                'date',
                'before_or_equal:now',
            ],
            ...MigraineRules::details(),
        ];
    }

    public function attributes(): array
    {
        return MigraineRules::attributes();
    }

    public function after(): array
    {
        return [
            function ($validator) {
                /** @var Migraine $migraine */
                $migraine = $this->route('migraine');
                $start = $this->date('started_at') ?? $migraine->started_at;
                $end = $this->has('ended_at') ? $this->date('ended_at') : $migraine->ended_at;

                if ($end && $end->lte($start)) {
                    $validator->errors()->add('ended_at', 'La fin doit être après le début.');
                }
            },
        ];
    }
}
