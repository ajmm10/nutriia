<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Food extends Model
{
    protected $table = 'foods';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'net_weight_g' => 'float',
            'kcal' => 'float',
            'protein_g' => 'float',
            'fat_g' => 'float',
            'carbs_g' => 'float',
            'is_vegetarian' => 'boolean',
        ];
    }

    public function subgroup(): BelongsTo
    {
        return $this->belongsTo(SmaeSubgroup::class, 'smae_subgroup_code', 'code');
    }

    /** Porción de un equivalente, p. ej. "1/2 taza". */
    public function portion(): string
    {
        return trim("{$this->portion_quantity} {$this->portion_unit}");
    }
}
