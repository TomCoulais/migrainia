<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Côté de la tête touché par la migraine (left / right / both, cf. config/migrainia.php).
 * La colonne "triggers" n'est plus utilisée par l'application mais elle est conservée
 * pour ne pas effacer les déclencheurs déjà saisis.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('migraines', function (Blueprint $table) {
            $table->string('side', 10)->nullable()->after('intensity');
        });
    }

    public function down(): void
    {
        Schema::table('migraines', function (Blueprint $table) {
            $table->dropColumn('side');
        });
    }
};
