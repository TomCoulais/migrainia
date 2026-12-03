<?php

namespace Database\Factories;

use App\Models\Migraine;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Migraine>
 */
class MigraineFactory extends Factory
{
    public function definition(): array
    {
        $start = now()->subDays(fake()->numberBetween(1, 90))->setTime(fake()->numberBetween(0, 23), fake()->numberBetween(0, 59));

        return [
            'user_id' => User::factory(),
            'started_at' => $start,
            'ended_at' => $start->copy()->addMinutes(fake()->numberBetween(30, 60 * 30)),
            'intensity' => fake()->numberBetween(1, 10),
            'symptoms' => fake()->randomElements(array_keys(config('migrainia.symptoms')), fake()->numberBetween(0, 3)),
            'triggers' => fake()->randomElements(array_keys(config('migrainia.triggers')), fake()->numberBetween(0, 2)),
            'medication' => fake()->optional()->randomElement(['Paracétamol 1 g', 'Ibuprofène 400 mg', 'Triptan']),
            'notes' => fake()->optional()->sentence(),
        ];
    }

    /** Chrono en cours. */
    public function active(): static
    {
        return $this->state(fn () => [
            'started_at' => now()->subMinutes(42),
            'ended_at' => null,
        ]);
    }
}
