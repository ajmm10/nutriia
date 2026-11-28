<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Se usa a partir del sprint 4 (menús con IA). */
    public function up(): void
    {
        Schema::create('menus', function (Blueprint $table) {
            $table->id();
            $table->foreignId('nutrition_plan_id')->constrained()->cascadeOnDelete();
            $table->string('origin', 10)->default('ai'); // ai, manual
            $table->string('status', 10)->default('draft'); // draft, approved
            $table->boolean('edited_after_ai')->default(false);
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
        });

        Schema::create('menu_meals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('menu_id')->constrained()->cascadeOnDelete();
            $table->string('meal_time', 40);
            $table->string('dish_name')->nullable();
            $table->unsignedTinyInteger('meal_order')->default(0);
        });

        Schema::create('menu_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('menu_meal_id')->constrained()->cascadeOnDelete();
            $table->foreignId('food_id')->constrained('foods');
            $table->decimal('equivalents', 4, 1);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('menu_items');
        Schema::dropIfExists('menu_meals');
        Schema::dropIfExists('menus');
    }
};
