<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Factories\MigraineFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property int $user_id
 * @property string|null $client_uuid
 * @property CarbonImmutable $started_at
 * @property CarbonImmutable|null $ended_at
 * @property int|null $duration_seconds
 * @property int|null $intensity
 * @property list<string>|null $symptoms
 * @property string|null $side left / right / both
 * @property string|null $medication
 * @property string|null $notes
 */
class Migraine extends Model
{
    /** @use HasFactory<MigraineFactory> */
    use HasFactory;

    /** Libellés des niveaux d'intensité (calendrier, pop-up après l'arrêt). */
    public const LEVEL_LABELS = [
        'none' => 'Non renseignée',
        'light' => 'Légère',
        'moderate' => 'Modérée',
        'strong' => 'Forte',
        'severe' => 'Sévère',
    ];

    /** Valeurs 0-10 regroupées par niveau, mêmes seuils que levelFor(). */
    public const LEVEL_VALUES = [
        'light' => [0, 1, 2, 3],
        'moderate' => [4, 5, 6],
        'strong' => [7, 8],
        'severe' => [9, 10],
    ];

    protected $fillable = [
        'client_uuid',
        'started_at',
        'ended_at',
        'duration_seconds',
        'intensity',
        'symptoms',
        'side',
        'medication',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'immutable_datetime',
            'ended_at' => 'immutable_datetime',
            'duration_seconds' => 'integer',
            'intensity' => 'integer',
            'symptoms' => 'array',
        ];
    }

    protected static function booted(): void
    {
        // La durée est toujours dérivée de started_at / ended_at : impossible d'oublier de la recalculer.
        static::saving(function (Migraine $migraine) {
            $migraine->duration_seconds = $migraine->ended_at
                ? (int) max(0, $migraine->started_at->diffInSeconds($migraine->ended_at))
                : null;
        });

        // Chaque migraine a un identifiant partagé avec les téléphones, même créée sur le web.
        static::creating(function (Migraine $migraine) {
            $migraine->client_uuid ??= (string) Str::uuid();
        });

        // Trace de la suppression : les autres appareils la retireront aussi.
        static::deleted(function (Migraine $migraine) {
            if ($migraine->client_uuid) {
                DB::table('migraine_tombstones')->insert([
                    'user_id' => $migraine->user_id,
                    'client_uuid' => $migraine->client_uuid,
                    'deleted_at' => now(),
                ]);
            }
        });
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Migraines dont le chrono tourne encore. */
    public function scopeActive(Builder $query): void
    {
        $query->whereNull('ended_at');
    }

    /** Migraines qui chevauchent l'intervalle [from, to] (bornes en UTC). */
    public function scopeOverlapping(Builder $query, CarbonInterface $from, CarbonInterface $to): void
    {
        $query->where('started_at', '<=', $to)
            ->where(fn (Builder $q) => $q->whereNull('ended_at')->orWhere('ended_at', '>=', $from));
    }

    public function isActive(): bool
    {
        return $this->ended_at === null;
    }

    /** Durée en secondes, y compris pour une migraine en cours. */
    public function elapsedSeconds(?CarbonInterface $now = null): int
    {
        $end = $this->ended_at ?? ($now ?? now());

        return (int) max(0, $this->started_at->diffInSeconds($end));
    }

    /**
     * Intensité regroupée en niveau pour le calendrier :
     * none (non renseignée), light 1-3 (0 inclus), moderate 4-6, strong 7-8, severe 9-10.
     */
    public function intensityLevel(): string
    {
        return self::levelFor($this->intensity);
    }

    public static function levelFor(?int $intensity): string
    {
        return match (true) {
            $intensity === null => 'none',
            $intensity <= 3 => 'light',
            $intensity <= 6 => 'moderate',
            $intensity <= 8 => 'strong',
            default => 'severe',
        };
    }

    /** @return list<string> */
    public function symptomLabels(): array
    {
        return self::labels($this->symptoms, config('migrainia.symptoms'));
    }

    public function sideLabel(): ?string
    {
        return $this->side ? (config('migrainia.sides')[$this->side] ?? $this->side) : null;
    }

    /**
     * @param  list<string>|null  $keys
     * @param  array<string, string>  $dictionary
     * @return list<string>
     */
    private static function labels(?array $keys, array $dictionary): array
    {
        return array_values(array_map(fn (string $key) => $dictionary[$key] ?? $key, $keys ?? []));
    }
}
