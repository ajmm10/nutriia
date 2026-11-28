<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('patients', function (Blueprint $table) {
            $table->id();
            // Dueño del paciente: cada nutriólogo solo ve a los suyos (global scope + policy).
            $table->foreignId('nutritionist_id')->constrained('users')->cascadeOnDelete();
            $table->string('name');
            $table->date('birth_date');
            $table->char('sex', 1); // F o M
            $table->string('phone', 20)->nullable();
            $table->string('email')->nullable();
            $table->string('occupation')->nullable();
            $table->string('goal')->nullable();
            $table->text('medical_history')->nullable();
            $table->boolean('is_vegetarian')->default(false);
            $table->string('region_preference', 20)->default('general');
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['nutritionist_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('patients');
    }
};
