<?php

namespace App\Models;

use App\Models\Concerns\BelongsToNutritionist;
use Database\Factories\PatientFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Patient extends Model
{
    /** @use HasFactory<PatientFactory> */
    use BelongsToNutritionist, HasFactory, SoftDeletes;

    public const SEXES = ['F' => 'Femenino', 'M' => 'Masculino'];

    public const REGIONS = ['general' => 'Sin preferencia', 'yucateco' => 'Comida yucateca'];

    public const EXCLUSION_REASONS = [
        'allergy' => 'Alergia',
        'intolerance' => 'Intolerancia',
        'dislike' => 'No le gusta',
        'other' => 'Otro',
    ];

    protected $fillable = [
        'name', 'birth_date', 'sex', 'phone', 'email', 'occupation', 'goal',
        'medical_history', 'is_vegetarian', 'region_preference', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'birth_date' => 'date',
            'is_vegetarian' => 'boolean',
        ];
    }

    public function consultations(): HasMany
    {
        return $this->hasMany(Consultation::class)->orderByDesc('consulted_at');
    }

    public function latestConsultation(): HasOne
    {
        return $this->hasOne(Consultation::class)->latestOfMany('consulted_at');
    }

    public function measurements(): HasManyThrough
    {
        return $this->hasManyThrough(Measurement::class, Consultation::class);
    }

    public function excludedFoods(): BelongsToMany
    {
        return $this->belongsToMany(Food::class, 'patient_excluded_foods')
            ->withPivot('reason')
            ->withTimestamps();
    }

    public function nutritionPlans(): HasMany
    {
        return $this->hasMany(NutritionPlan::class)->latest('id');
    }

    /** Alias para las rutas anidadas: pacientes/{patient}/planes/{plan}. */
    public function plans(): HasMany
    {
        return $this->nutritionPlans();
    }

    public function activePlan(): HasOne
    {
        return $this->hasOne(NutritionPlan::class)->where('status', 'active')->latestOfMany('id');
    }

    /** Última medición registrada (la de la consulta más reciente que tenga medición). */
    public function latestMeasurement(): ?Measurement
    {
        return $this->consultations()->whereHas('measurement')->with('measurement')->first()?->measurement;
    }

    public function age(): int
    {
        return (int) $this->birth_date->diffInYears(now());
    }

    public function sexLabel(): string
    {
        return self::SEXES[$this->sex] ?? $this->sex;
    }

    public function initials(): string
    {
        return collect(explode(' ', trim($this->name)))
            ->filter()
            ->take(2)
            ->map(fn (string $part) => mb_strtoupper(mb_substr($part, 0, 1)))
            ->implode('');
    }
}
