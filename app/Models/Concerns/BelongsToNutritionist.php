<?php

namespace App\Models\Concerns;

use App\Models\Scopes\OwnedByNutritionistScope;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;

/**
 * Para modelos que pertenecen a un nutriólogo (columna nutritionist_id):
 * - aplica el global scope de aislamiento;
 * - al crear, asigna el nutriólogo en sesión si no se indicó otro.
 */
trait BelongsToNutritionist
{
    public static function bootBelongsToNutritionist(): void
    {
        static::addGlobalScope(new OwnedByNutritionistScope);

        static::creating(function ($model) {
            if (empty($model->nutritionist_id) && Auth::check()) {
                $model->nutritionist_id = Auth::id();
            }
        });
    }

    public function nutritionist(): BelongsTo
    {
        return $this->belongsTo(User::class, 'nutritionist_id');
    }
}
