<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** Menú de un plan (sprint 4). Lo generado por IA nace como borrador. */
class Menu extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['edited_after_ai' => 'boolean', 'approved_at' => 'datetime'];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(NutritionPlan::class, 'nutrition_plan_id');
    }

    public function meals(): HasMany
    {
        return $this->hasMany(MenuMeal::class)->orderBy('meal_order');
    }

    public function aiGenerations(): MorphMany
    {
        return $this->morphMany(AiGeneration::class, 'generatable');
    }
}
