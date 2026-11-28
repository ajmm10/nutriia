<?php

namespace App\Policies;

use App\Models\Consultation;
use App\Models\User;

/** Una consulta es del nutriólogo dueño del paciente. */
class ConsultationPolicy
{
    public function view(User $user, Consultation $consultation): bool
    {
        return $this->owns($user, $consultation);
    }

    public function update(User $user, Consultation $consultation): bool
    {
        return $this->owns($user, $consultation);
    }

    public function delete(User $user, Consultation $consultation): bool
    {
        return $this->owns($user, $consultation);
    }

    private function owns(User $user, Consultation $consultation): bool
    {
        // withoutGlobalScopes: la policy decide por sí misma, sin depender del scope.
        $patient = $consultation->patient()->withoutGlobalScopes()->first();

        return $patient !== null && $patient->nutritionist_id === $user->id;
    }
}
