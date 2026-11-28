<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SmaeSubgroup extends Model
{
    protected $primaryKey = 'code';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'kcal' => 'float',
            'protein_g' => 'float',
            'fat_g' => 'float',
            'carbs_g' => 'float',
            'is_combined' => 'boolean',
            'members' => 'array',
        ];
    }

    public function foods(): HasMany
    {
        return $this->hasMany(Food::class, 'smae_subgroup_code', 'code');
    }

    /** Códigos de subgrupo que cuentan para este código del plan. */
    public function memberCodes(): array
    {
        return $this->is_combined ? $this->members : [$this->code];
    }
}
