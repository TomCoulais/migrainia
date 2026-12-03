<?php

namespace App\Http\Resources;

use App\Models\Migraine;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Migraine */
class MigraineResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'client_uuid' => $this->client_uuid,
            'started_at' => $this->started_at->toIso8601ZuluString(),
            'ended_at' => $this->ended_at?->toIso8601ZuluString(),
            'is_active' => $this->isActive(),
            'duration_seconds' => $this->duration_seconds,
            'elapsed_seconds' => $this->elapsedSeconds(),
            'intensity' => $this->intensity,
            'intensity_level' => $this->intensityLevel(),
            'symptoms' => $this->symptoms ?? [],
            'triggers' => $this->triggers ?? [],
            'medication' => $this->medication,
            'notes' => $this->notes,
            'created_at' => $this->created_at?->toIso8601ZuluString(),
            'updated_at' => $this->updated_at?->toIso8601ZuluString(),
        ];
    }
}
