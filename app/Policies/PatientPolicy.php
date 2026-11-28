<?php

namespace App\Policies;

use App\Models\Patient;
use App\Models\User;

/**
 * Segunda capa de aislamiento (la primera es el global scope):
 * un nutriólogo solo puede ver o modificar a sus propios pacientes.
 */
class PatientPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Patient $patient): bool
    {
        return $patient->nutritionist_id === $user->id;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, Patient $patient): bool
    {
        return $patient->nutritionist_id === $user->id;
    }

    public function delete(User $user, Patient $patient): bool
    {
        return $patient->nutritionist_id === $user->id;
    }
}
