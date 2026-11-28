<?php

namespace Database\Factories;

use App\Models\Consultation;
use App\Models\Measurement;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Measurement>
 */
class MeasurementFactory extends Factory
{
    public function definition(): array
    {
        return [
            'consultation_id' => Consultation::factory(),
            'weight_kg' => fake()->randomFloat(1, 50, 110),
            'height_cm' => fake()->randomFloat(1, 150, 190),
            'waist_cm' => fake()->randomFloat(1, 65, 110),
            'hip_cm' => fake()->randomFloat(1, 85, 120),
            'body_fat_pct' => fake()->randomFloat(1, 15, 40),
        ];
    }
}
