<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Identifiant généré par l'app mobile hors-ligne : permet de renvoyer
     * une migraine plusieurs fois sans jamais créer de doublon.
     */
    public function up(): void
    {
        Schema::table('migraines', function (Blueprint $table) {
            $table->uuid('client_uuid')->nullable()->after('user_id');
            $table->unique(['user_id', 'client_uuid']);
        });
    }

    public function down(): void
    {
        Schema::table('migraines', function (Blueprint $table) {
            $table->dropUnique(['user_id', 'client_uuid']);
            $table->dropColumn('client_uuid');
        });
    }
};
