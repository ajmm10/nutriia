<?php

namespace App\Models;

use Database\Factories\MeasurementFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Mediciones antropométricas de una consulta.
 * Los indicadores (IMC, índice cintura-cadera) los calcula el código, nunca la IA.
 */
class Measurement extends Model
{
    /** @use HasFactory<MeasurementFactory> */
    use HasFactory;

    protected $fillable = ['weight_kg', 'height_cm', 'waist_cm', 'hip_cm', 'body_fat_pct'];

    protected function casts(): array
    {
        return [
            'weight_kg' => 'float',
            'height_cm' => 'float',
            'waist_cm' => 'float',
            'hip_cm' => 'float',
            'body_fat_pct' => 'float',
        ];
    }

    public function consultation(): BelongsTo
    {
        return $this->belongsTo(Consultation::class);
    }

    /** Índice de masa corporal: peso (kg) / talla (m)². */
    public function bmi(): ?float
    {
        if (! $this->weight_kg || ! $this->height_cm) {
            return null;
        }

        // kg × 10 000 / cm² evita el error de punto flotante de dividir entre 100:
        // 80 / 1.6² da 31.2499…, y desde PHP 8.4 round() lo deja en 31.2 en lugar de 31.3.
        return round($this->weight_kg * 10000 / ($this->height_cm * $this->height_cm), 1);
    }

    /** Clasificación del IMC según la OMS (adultos). */
    public function bmiCategory(): ?string
    {
        $bmi = $this->bmi();

        return match (true) {
            $bmi === null => null,
            $bmi < 18.5 => 'Bajo peso',
            $bmi < 25 => 'Peso normal',
            $bmi < 30 => 'Sobrepeso',
            $bmi < 35 => 'Obesidad grado I',
            $bmi < 40 => 'Obesidad grado II',
            default => 'Obesidad grado III',
        };
    }

    /** Índice cintura-cadera. */
    public function waistHipRatio(): ?float
    {
        if (! $this->waist_cm || ! $this->hip_cm) {
            return null;
        }

        return round($this->waist_cm / $this->hip_cm, 2);
    }
}
