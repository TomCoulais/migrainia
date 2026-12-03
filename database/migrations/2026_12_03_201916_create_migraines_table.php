<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('migraines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->dateTime('started_at');                // UTC
            $table->dateTime('ended_at')->nullable();      // UTC, null = chrono en cours
            $table->unsignedInteger('duration_seconds')->nullable();
            $table->unsignedTinyInteger('intensity')->nullable(); // 0-10
            $table->json('symptoms')->nullable();
            $table->json('triggers')->nullable();
            $table->string('medication')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'started_at']);
            $table->index(['user_id', 'ended_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('migraines');
    }
};
