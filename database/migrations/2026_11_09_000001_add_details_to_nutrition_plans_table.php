<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Sprint 3: se guardan los datos con los que se calculó el plan (para que el
     * cálculo se pueda reproducir aunque cambien las mediciones) y el efecto térmico.
     */
    public function up(): void
    {
        Schema::table('nutrition_plans', function (Blueprint $table) {
            $table->decimal('weight_kg', 5, 2)->nullable()->after('consultation_id');
            $table->decimal('height_cm', 5, 1)->nullable()->after('weight_kg');
            $table->unsignedTinyInteger('age_years')->nullable()->after('height_cm');
            $table->boolean('include_thermic_effect')->default(false)->after('activity_factor');
            $table->decimal('kcal_adjustment', 6, 1)->default(0)->after('tdee_kcal');
            $table->text('notes')->nullable()->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('nutrition_plans', function (Blueprint $table) {
            $table->dropColumn(['weight_kg', 'height_cm', 'age_years', 'include_thermic_effect', 'kcal_adjustment', 'notes']);
        });
    }
};
