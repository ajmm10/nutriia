<?php

namespace App\Models;

use App\Models\Concerns\BelongsToNutritionist;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** Métricas de cada uso de la IA (sprint 5). */
class AiGeneration extends Model
{
    use BelongsToNutritionist;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['valid_first_try' => 'boolean', 'valid_final' => 'boolean', 'errors' => 'array'];
    }

    public function generatable(): MorphTo
    {
        return $this->morphTo();
    }
}
