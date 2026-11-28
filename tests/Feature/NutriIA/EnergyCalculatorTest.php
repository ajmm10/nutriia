<?php

namespace Tests\Feature\NutriIA;

use App\Nutrition\EnergyCalculator;
use App\Nutrition\PlanTotals;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Valores calculados a mano con los coeficientes publicados de cada ecuación. */
class EnergyCalculatorTest extends TestCase
{
    public static function bmrCases(): array
    {
        // fórmula, sexo, peso, talla, edad, GEB esperado
        return [
            'Mifflin mujer' => ['mifflin_st_jeor', 'F', 70, 160, 30, 1390.7],   // 699.3 + 1000 - 147.6 - 161
            'Mifflin hombre' => ['mifflin_st_jeor', 'M', 80, 175, 40, 1701.2],  // 799.2 + 1093.75 - 196.8 + 5
            'Harris-Benedict mujer' => ['harris_benedict', 'F', 70, 160, 30, 1480.2],  // 655.1 + 669.41 + 296 - 140.28
            'Harris-Benedict hombre' => ['harris_benedict', 'M', 80, 175, 40, 1771.0], // 66.5 + 1100 + 875.525 - 271
            'Roza-Shizgal mujer' => ['roza_shizgal', 'F', 70, 160, 30, 1460.7],    // 447.593 + 647.29 + 495.68 - 129.9
            'Roza-Shizgal hombre' => ['roza_shizgal', 'M', 80, 175, 40, 1772.9],   // 88.362 + 1071.76 + 839.825 - 227.08
            'Owen mujer' => ['owen', 'F', 70, 160, 30, 1297.6],                      // 795 + 502.6
            'Owen hombre' => ['owen', 'M', 80, 175, 40, 1695.0],                     // 879 + 816
        ];
    }

    #[DataProvider('bmrCases')]
    public function test_bmr_matches_hand_calculation(string $formula, string $sex, float $w, float $h, int $age, float $expected): void
    {
        $this->assertEqualsWithDelta($expected, EnergyCalculator::bmr($formula, $sex, $w, $h, $age), 0.06);
    }

    public function test_tdee_applies_activity_factor_and_thermic_effect(): void
    {
        $this->assertSame(1668.8, EnergyCalculator::tdee(1390.7, 1.2, false));
        $this->assertSame(1835.7, EnergyCalculator::tdee(1390.7, 1.2, true));   // × 1.10
    }

    public function test_minors_only_get_manual_capture(): void
    {
        $this->assertSame(['manual'], array_keys(EnergyCalculator::availableFor(15)));
        $this->assertArrayHasKey('mifflin_st_jeor', EnergyCalculator::availableFor(18));
    }

    public function test_unknown_formula_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        EnergyCalculator::bmr('valencia', 'F', 70, 160, 30);
    }

    public function test_macro_grams(): void
    {
        // 2000 kcal: 20 % P = 100 g, 30 % L = 66.7 g, 50 % HC = 250 g
        $this->assertSame(['protein' => 100.0, 'fat' => 66.7, 'carbs' => 250.0], PlanTotals::macroGrams(2000, 20, 30, 50));
    }

    public function test_adequacy_range(): void
    {
        $this->assertTrue(PlanTotals::isAdequate(PlanTotals::adequacy(1900, 2000)));   // 95 %
        $this->assertFalse(PlanTotals::isAdequate(PlanTotals::adequacy(1800, 2000)));  // 90 %
    }
}
