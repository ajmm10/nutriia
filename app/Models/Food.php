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

    /** Porción para N equivalentes: escala la cantidad del SMAE ("1/2 taza" × 3 = "1 1/2 taza"). */
    public function portionFor(float $equivalents): string
    {
        $quantity = self::parseQuantity((string) $this->portion_quantity);
        if ($quantity === null) {
            return trim("{$equivalents} × {$this->portion()}");
        }

        $value = $quantity * $equivalents;
        // Gramos y mililitros se redondean a entero: "67 1/2 g" no se mide en la cocina.
        if (in_array(mb_strtolower(trim((string) $this->portion_unit)), ['g', 'ml', 'gr', 'gramos', 'mililitros'], true)) {
            return number_format(round($value)).' '.$this->portion_unit;
        }

        return trim(self::formatQuantity($value).' '.$this->portion_unit);
    }

    /** "1 1/2" → 1.5, "1/3" → 0.333…, "40" → 40, "1.5" → 1.5 */
    public static function parseQuantity(string $text): ?float
    {
        $text = trim($text);
        if (preg_match('/^(\d+)\s+(\d+)\/(\d+)$/', $text, $m)) {
            return (int) $m[1] + (int) $m[2] / max((int) $m[3], 1);
        }
        if (preg_match('/^(\d+)\/(\d+)$/', $text, $m)) {
            return (int) $m[1] / max((int) $m[2], 1);
        }

        return is_numeric($text) ? (float) $text : null;
    }

    /** 1.5 → "1 1/2", 0.5 → "1/2", 100 → "100", 1.3 → "1.3" (fracciones de cocina: medios, tercios, cuartos, quintos, sextos y octavos). */
    public static function formatQuantity(float $value): string
    {
        $whole = (int) floor($value + 1e-9);
        $rest = $value - $whole;
        if ($rest < 0.02) {
            return (string) $whole;
        }
        if ($rest > 0.98) {
            return (string) ($whole + 1);
        }
        foreach ([2, 3, 4, 5, 6, 8] as $den) {
            $num = (int) round($rest * $den);
            if ($num > 0 && $num < $den && abs($rest * $den - $num) < 0.03) {
                $fraction = "{$num}/{$den}";

                return $whole > 0 ? "{$whole} {$fraction}" : $fraction;
            }
        }

        return rtrim(rtrim(number_format($value, 1, '.', ''), '0'), '.');
    }
}
