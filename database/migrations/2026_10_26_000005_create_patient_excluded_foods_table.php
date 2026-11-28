<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('patient_excluded_foods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->constrained()->cascadeOnDelete();
            $table->foreignId('food_id')->constrained('foods')->cascadeOnDelete();
            $table->string('reason', 20)->default('dislike'); // allergy, intolerance, dislike, other
            $table->timestamps();

            $table->unique(['patient_id', 'food_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('patient_excluded_foods');
    }
};
