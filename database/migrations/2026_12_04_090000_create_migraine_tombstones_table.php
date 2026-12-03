<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Actualisation automatique entre appareils.
 * - Toute migraine reçoit un client_uuid (même créée sur le web), pour que le téléphone puisse la recevoir.
 * - Une suppression laisse une trace (tombstone) pour que les autres appareils la suppriment aussi.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('migraine_tombstones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->uuid('client_uuid');
            $table->timestamp('deleted_at')->useCurrent();
            $table->index(['user_id', 'deleted_at']);
        });

        DB::table('migraines')->whereNull('client_uuid')->orderBy('id')->each(function ($row) {
            DB::table('migraines')->where('id', $row->id)->update(['client_uuid' => (string) Str::uuid()]);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('migraine_tombstones');
    }
};
