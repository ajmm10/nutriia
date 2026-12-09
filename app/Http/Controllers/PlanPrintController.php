<?php

namespace App\Http\Controllers;

use App\Models\Food;
use App\Models\NutritionPlan;
use App\Models\Patient;
use App\Models\SmaeSubgroup;
use App\Nutrition\PlanTotals;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Hoja imprimible del plan de alimentación con el resumen del paciente.
 * Se imprime (o se guarda como PDF) desde el diálogo del navegador.
 */
class PlanPrintController extends Controller
{
    /** Ejemplos de alimentos por grupo en la lista de intercambio. */
    public const EXAMPLES_PER_GROUP = 6;

    public function __invoke(Patient $patient, NutritionPlan $plan): View
    {
        abort_unless($plan->patient_id === $patient->id, 404);
        Gate::authorize('view', $plan);

        $plan->load('equivalents');
        $subgroups = SmaeSubgroup::orderBy('sort_order')->get()->keyBy('code');
        $grid = $plan->grid();
        $totals = PlanTotals::fromGrid($grid, $subgroups);
        $codes = $subgroups->keys()->filter(fn ($c) => isset($totals->bySubgroup[$c]))->values();

        $measurements = $patient->consultations()->whereHas('measurement')->with('measurement')->limit(3)->get()
            ->map->measurement;

        return view('plans.print', [
            'patient' => $patient,
            'plan' => $plan,
            'nutritionist' => $patient->nutritionist,
            'subgroups' => $subgroups,
            'grid' => $grid,
            'times' => array_keys($grid),
            'codes' => $codes,
            'totals' => $totals,
            'goal' => $plan->macroGrams(),
            'measurements' => $measurements,
            'excluded' => $patient->excludedFoods()->orderBy('name')->get(),
            'examples' => $this->examples($patient, $codes, $subgroups),
            // El aprobado más reciente; si no hay, el borrador más reciente (con la nota "Borrador, sin aprobar").
            'menu' => $plan->menus()->with('meals.items.food')->where('status', 'approved')->latest('approved_at')->latest('id')->first()
                ?? $plan->menus()->with('meals.items.food')->latest('id')->first(),
        ]);
    }

    /**
     * Alimentos de ejemplo para cada grupo del plan, respetando exclusiones,
     * si es vegetariano y su preferencia regional. Las porciones son las del SMAE.
     */
    private function examples(Patient $patient, $codes, $subgroups): array
    {
        $excludedIds = $patient->excludedFoods()->pluck('foods.id');
        $examples = [];

        foreach ($codes as $code) {
            $query = Food::query()
                ->whereIn('smae_subgroup_code', $subgroups[$code]->memberCodes())
                ->whereNotIn('id', $excludedIds);

            if ($patient->is_vegetarian) {
                $query->where('is_vegetarian', true);
            }
            if ($patient->region_preference === 'yucateco') {
                $query->orderByRaw("case when region = 'yucateco' then 0 else 1 end");
            }

            $examples[$code] = $query->orderBy('name')->limit(self::EXAMPLES_PER_GROUP)->get();
        }

        return $examples;
    }
}
