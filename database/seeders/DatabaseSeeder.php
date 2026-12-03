<?php

namespace Database\Seeders;

use App\Models\Migraine;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Données de démo (dev uniquement) : php artisan migrate:fresh --seed
     * Compte : demo@migrainia.test / password
     */
    public function run(): void
    {
        $user = User::factory()->create([
            'name' => 'Compte Démo',
            'email' => 'demo@migrainia.test',
            'timezone' => 'Europe/Paris',
        ]);

        Migraine::factory()->count(18)->for($user)->create();

        // Une migraine à cheval sur minuit, pour vérifier l'affichage sur deux jours.
        Migraine::factory()->for($user)->create([
            'started_at' => now('Europe/Paris')->subDays(4)->setTime(22, 30)->utc(),
            'ended_at' => now('Europe/Paris')->subDays(3)->setTime(6, 15)->utc(),
            'intensity' => 8,
        ]);
    }
}
