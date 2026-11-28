<?php

namespace App\Models;

use App\Nutrition\EnergyCalculator;
use App\Nutrition\PlanTotals;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Plan de alimentación. Todo lo numérico lo calcula el código. */
class NutritionPlan extends Model
{
    public const STATUSES = ['draft' => 'Borrador', 'active' => 'Vigente', 'archived' => 'Anterior'];

    /** Tiempos de comida predeterminados, en orden. */
    public const MEAL_TIMES = ['Desayuno', 'Colación matutina', 'Comida', 'Colación vespertina', 'Cena'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'weight_kg' => 'float',
            'height_cm' => 'float',
            'age_years' => 'integer',
            'activity_factor' => 'float',
            'include_thermic_effect' => 'boolean',
            'bmr_kcal' => 'float',
            'tdee_kcal' => 'float',
            'kcal_adjustment' => 'float',
            'target_kcal' => 'float',
            'protein_pct' => 'float',
            'fat_pct' => 'float',
            'carbs_pct' => 'float',
        ];
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function consultation(): BelongsTo
    {
        return $this->belongsTo(Consultation::class);
    }

    public function equivalents(): HasMany
    {
        return $this->hasMany(PlanEquivalent::class)->orderBy('meal_order');
    }

    public function menus(): HasMany
    {
        return $this->hasMany(Menu::class);
    }

    public function formulaLabel(): string
    {
        return EnergyCalculator::FORMULAS[$this->formula]['label'] ?? $this->formula;
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    /** Gramos meta de cada macronutrimento. */
    public function macroGrams(): array
    {
        return PlanTotals::macroGrams($this->target_kcal, $this->protein_pct, $this->fat_pct, $this->carbs_pct);
    }

    /** Equivalentes como cuadrícula: tiempo => [código => equivalentes]. */
    public function grid(): array
    {
        $grid = [];
        foreach ($this->equivalents as $row) {
            $grid[$row->meal_time][$row->smae_subgroup_code] = $row->equivalents;
        }

        return $grid;
    }

    public function totals(): PlanTotals
    {
        return PlanTotals::fromGrid($this->grid());
    }
}
