<?php

namespace App\Models\Scopes;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Support\Facades\Auth;

/**
 * Filtra automáticamente cada consulta por el nutriólogo que inició sesión.
 *
 * Así, aunque una vista o un componente olvide filtrar, nunca aparecen pacientes
 * de otro nutriólogo. Sin sesión (seeders, consola, colas) no filtra.
 */
class OwnedByNutritionistScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        if (Auth::check()) {
            $builder->where($model->qualifyColumn('nutritionist_id'), Auth::id());
        }
    }
}
