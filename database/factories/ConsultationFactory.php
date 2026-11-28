<?php

namespace Database\Factories;

use App\Models\Consultation;
use App\Models\Patient;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Consultation>
 */
class ConsultationFactory extends Factory
{
    public function definition(): array
    {
        return [
            'patient_id' => Patient::factory(),
            'consulted_at' => fake()->dateTimeBetween('-3 months'),
            'reason' => 'Seguimiento',
            'notes' => fake()->randomElement([
                'Buen apego al plan. Refiere menos antojos por la tarde.',
                'Le costó seguir la cena entre semana; se ajustarán horarios.',
                'Aumentó la actividad física: camina 30 minutos diarios.',
                'Refiere más saciedad con las colaciones. Sin molestias digestivas.',
                'Fines de semana con comidas fuera de casa; revisar opciones.',
            ]),
            'summary_status' => 'none',
        ];
    }
}
