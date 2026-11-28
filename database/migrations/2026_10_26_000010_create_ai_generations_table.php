<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Registro de cada uso de la IA: son las métricas del piloto (sprint 5). */
    public function up(): void
    {
        Schema::create('ai_generations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('nutritionist_id')->constrained('users')->cascadeOnDelete();
            $table->morphs('generatable'); // Menu o Consultation
            $table->string('provider', 20);
            $table->string('model', 60);
            $table->unsignedTinyInteger('attempts')->default(1);
            $table->boolean('valid_first_try')->default(false);
            $table->boolean('valid_final')->default(false);
            $table->json('errors')->nullable();
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->unsignedInteger('latency_ms')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_generations');
    }
};
