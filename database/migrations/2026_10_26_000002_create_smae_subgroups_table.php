<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Subgrupos del SMAE (tabla 2 del libro) y grupos combinados (AOA, ACE, LEC, CER).
     * Es una tabla de referencia: la llena SmaeSubgroupSeeder.
     */
    public function up(): void
    {
        Schema::create('smae_subgroups', function (Blueprint $table) {
            $table->string('code', 10)->primary();
            $table->string('group_name');
            $table->string('subgroup_name')->nullable();
            $table->string('label');
            $table->decimal('kcal', 6, 1);
            $table->decimal('protein_g', 5, 1);
            $table->decimal('fat_g', 5, 1);
            $table->decimal('carbs_g', 5, 1);
            // Grupo combinado: cualquier alimento de sus subgrupos cuenta para él (p. ej. "Carne y sustitutos").
            $table->boolean('is_combined')->default(false);
            $table->json('members')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('smae_subgroups');
    }
};
