<?php

namespace App\Nutrition;

use InvalidArgumentException;

/**
 * Gasto energético basal (GEB) y total (GET).
 *
 * Todo el cálculo lo hace este código, nunca la IA. Solo se incluyen las ecuaciones
 * cuyos coeficientes están verificados; Valencia, FAO/OMS/UNU, Schofield e IOM se
 * agregarán al transcribirlas del Manual de fórmulas y tablas para la intervención
 * nutriológica (Palafox y Ledesma). Mientras tanto, el nutriólogo puede capturar el
 * GEB a mano con la opción "manual".
 */
class EnergyCalculator
{
    public const DEFAULT_FORMULA = 'mifflin_st_jeor';

    /** Ecuaciones disponibles para adultos (18 años o más). */
    public const FORMULAS = [
        'mifflin_st_jeor' => [
            'label' => 'Mifflin-St Jeor (1990)',
            'note' => 'Recomendada por su precisión en adultos, incluso con sobrepeso u obesidad.',
        ],
        'harris_benedict' => [
            'label' => 'Harris-Benedict (1919)',
            'note' => 'La referencia clásica para adultos.',
        ],
        'roza_shizgal' => [
            'label' => 'Harris-Benedict revisada por Roza y Shizgal (1984)',
            'note' => 'Coeficientes de Harris-Benedict ajustados.',
        ],
        'owen' => [
            'label' => 'Owen (1986–1987)',
            'note' => 'Simplificada: usa solo el peso.',
        ],
        'manual' => [
            'label' => 'Captura manual',
            'note' => 'Para usar otra ecuación (Valencia, FAO/OMS, pediátricas) o calorimetría.',
        ],
    ];

    /** Factores de actividad física habituales (multiplican el GEB). El nutriólogo puede escribir otro. */
    public const ACTIVITY_LEVELS = [
        '1.2' => 'Sedentario (1.2)',
        '1.375' => 'Actividad ligera (1.375)',
        '1.55' => 'Actividad moderada (1.55)',
        '1.725' => 'Actividad intensa (1.725)',
        '1.9' => 'Actividad muy intensa (1.9)',
    ];

    /** Efecto térmico de los alimentos, como fracción del gasto. */
    public const THERMIC_EFFECT = 0.10;

    public const ADULT_AGE = 18;

    /**
     * Gasto energético basal en kcal/día.
     *
     * @param  string  $sex  'F' o 'M'
     */
    public static function bmr(string $formula, string $sex, float $weightKg, float $heightCm, int $age): float
    {
        if (! in_array($sex, ['F', 'M'], true)) {
            throw new InvalidArgumentException("Sexo no válido: {$sex}");
        }
        $m = $sex === 'M';

        $kcal = match ($formula) {
            'mifflin_st_jeor' => 9.99 * $weightKg + 6.25 * $heightCm - 4.92 * $age + ($m ? 5 : -161),
            'harris_benedict' => $m
                ? 66.5 + 13.75 * $weightKg + 5.003 * $heightCm - 6.775 * $age
                : 655.1 + 9.563 * $weightKg + 1.850 * $heightCm - 4.676 * $age,
            'roza_shizgal' => $m
                ? 88.362 + 13.397 * $weightKg + 4.799 * $heightCm - 5.677 * $age
                : 447.593 + 9.247 * $weightKg + 3.098 * $heightCm - 4.330 * $age,
            'owen' => $m ? 879 + 10.2 * $weightKg : 795 + 7.18 * $weightKg,
            default => throw new InvalidArgumentException("Fórmula no disponible: {$formula}"),
        };

        return round($kcal, 1);
    }

    /** Gasto energético total: GEB × factor de actividad, más el efecto térmico si se indica. */
    public static function tdee(float $bmr, float $activityFactor, bool $includeThermicEffect): float
    {
        $total = $bmr * $activityFactor;
        if ($includeThermicEffect) {
            $total *= 1 + self::THERMIC_EFFECT;
        }

        return round($total, 1);
    }

    /** Fórmulas que se pueden usar con un paciente de esta edad. */
    public static function availableFor(int $age): array
    {
        if ($age >= self::ADULT_AGE) {
            return self::FORMULAS;
        }

        return ['manual' => self::FORMULAS['manual']];
    }
}
