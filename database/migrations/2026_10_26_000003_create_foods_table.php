<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('foods', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('smae_subgroup_code', 10);
            $table->foreign('smae_subgroup_code')->references('code')->on('smae_subgroups');
            // Porción de UN equivalente, tal como viene en el SMAE ("1/2" taza, "30" g...).
            $table->string('portion_quantity', 10);
            $table->string('portion_unit', 30);
            $table->decimal('net_weight_g', 7, 1)->nullable();
            $table->decimal('kcal', 6, 1);
            $table->decimal('protein_g', 5, 1);
            $table->decimal('fat_g', 5, 1);
            $table->decimal('carbs_g', 5, 1);
            $table->string('region', 20)->default('general');
            $table->boolean('is_vegetarian')->default(false);
            $table->unsignedSmallInteger('source_page')->nullable();
            $table->timestamps();

            $table->index('smae_subgroup_code');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('foods');
    }
};
