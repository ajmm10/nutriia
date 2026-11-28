<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('consultations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->constrained()->cascadeOnDelete();
            $table->dateTime('consulted_at');
            $table->string('reason')->nullable();
            $table->text('notes')->nullable();
            // Resumen generado por IA (sprint 4). Siempre nace como borrador.
            $table->json('ai_summary')->nullable();
            $table->string('summary_status', 10)->default('none'); // none, draft, approved
            $table->timestamps();

            $table->index(['patient_id', 'consulted_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('consultations');
    }
};
