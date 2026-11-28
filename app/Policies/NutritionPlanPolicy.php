<?php

namespace App\Policies;

use App\Models\NutritionPlan;
use App\Models\User;

/** Un plan es del nutriólogo dueño del paciente. */
class NutritionPlanPolicy
{
    public function view(User $user, NutritionPlan $plan): bool
    {
        return $this->owns($user, $plan);
    }

    public function update(User $user, NutritionPlan $plan): bool
    {
        return $this->owns($user, $plan);
    }

    private function owns(User $user, NutritionPlan $plan): bool
    {
        $patient = $plan->patient()->withoutGlobalScopes()->first();

        return $patient !== null && $patient->nutritionist_id === $user->id;
    }
}
