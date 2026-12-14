<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Se usa a partir del sprint 3 (cálculo energético y plan por equivalentes). */
    public function up(): void
    {
        Schema::create('nutrition_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->constrained()->cascadeOnDelete();
            $table->foreignId('consultation_id')->nullable()->constrained()->nullOnDelete();
            $table->string('formula', 30)->default('mifflin_st_jeor');
            $table->decimal('activity_factor', 4, 3);
            $table->decimal('bmr_kcal', 7, 1);
            $table->decimal('tdee_kcal', 7, 1);
            $table->decimal('target_kcal', 7, 1);
            $table->decimal('protein_pct', 4, 1);
            $table->decimal('fat_pct', 4, 1);
            $table->decimal('carbs_pct', 4, 1);
            $table->string('status', 10)->default('draft'); // draft, active, archived
            $table->timestamps();
        });

        Schema::create('plan_equivalents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('nutrition_plan_id')->constrained()->cascadeOnDelete();
            $table->string('meal_time', 40);
            $table->string('smae_subgroup_code', 10);
            $table->foreign('smae_subgroup_code')->references('code')->on('smae_subgroups');
            $table->decimal('equivalents', 4, 1);
            $table->unsignedTinyInteger('meal_order')->default(0);

            // Nombre corto: el automático pasa de 64 caracteres y MySQL lo rechaza.
            $table->unique(['nutrition_plan_id', 'meal_time', 'smae_subgroup_code'], 'plan_equivalents_unico');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plan_equivalents');
        Schema::dropIfExists('nutrition_plans');
    }
};
