<?php

namespace Database\Factories;

use App\Models\Patient;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Patient>
 */
class PatientFactory extends Factory
{
    public function definition(): array
    {
        $sex = fake()->randomElement(['F', 'M']);

        return [
            'nutritionist_id' => User::factory(),
            'name' => fake('es_ES')->name($sex === 'F' ? 'female' : 'male'),
            'birth_date' => fake()->dateTimeBetween('-70 years', '-18 years')->format('Y-m-d'),
            'sex' => $sex,
            'phone' => fake()->numerify('999#######'),
            'email' => fake()->safeEmail(),
            'goal' => fake()->randomElement(['Bajar de peso', 'Mantener peso', 'Ganar masa muscular']),
            'is_vegetarian' => false,
            'region_preference' => 'general',
        ];
    }
}
