<?php

namespace Database\Seeders;

use App\Models\Consultation;
use App\Models\Food;
use App\Models\Measurement;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Datos de demostración: dos nutriólogos con sus propios pacientes,
 * para comprobar a mano que cada uno solo ve a los suyos.
 *
 *   demo@nutriia.test   / password
 *   demo2@nutriia.test  / password
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        $ana = User::factory()->create([
            'name' => 'Ana Nutrióloga',
            'email' => 'demo@nutriia.test',
            'professional_license' => '12345678',
        ]);

        $luis = User::factory()->create([
            'name' => 'Luis Nutriólogo',
            'email' => 'demo2@nutriia.test',
        ]);

        $this->patientWithHistory($ana, [
            'name' => 'María Fernanda Pech', 'sex' => 'F', 'birth_date' => '1990-03-14',
            'goal' => 'Bajar de peso', 'region_preference' => 'yucateco', 'occupation' => 'Contadora',
        ], [[82.4, 88], [80.9, 86.5], [79.6, 85]], 162);

        $this->patientWithHistory($ana, [
            'name' => 'José Canul', 'sex' => 'M', 'birth_date' => '1967-11-02',
            'goal' => 'Control de glucosa', 'medical_history' => 'Diabetes tipo 2 desde 2019. Metformina.',
            'region_preference' => 'yucateco',
        ], [[91.2, 104], [90.1, 102]], 170);

        $sofia = $this->patientWithHistory($ana, [
            'name' => 'Sofía Herrera', 'sex' => 'F', 'birth_date' => '1998-07-21',
            'goal' => 'Mantener peso', 'is_vegetarian' => true,
        ], [[58.3, 70]], 165);

        $peanut = Food::where('name', 'like', 'Cacahuate%')->first();
        if ($peanut) {
            $sofia->excludedFoods()->attach($peanut->id, ['reason' => 'allergy']);
        }

        $this->patientWithHistory($luis, [
            'name' => 'Paciente de otro nutriólogo', 'sex' => 'M', 'birth_date' => '1985-01-30',
            'goal' => 'Ganar masa muscular',
        ], [[70.5, 80]], 178);
    }

    /**
     * @param  array<int, array{0: float, 1: float}>  $history  [peso, cintura] por consulta, de la más antigua a la más reciente
     */
    private function patientWithHistory(User $nutritionist, array $attributes, array $history, float $height): Patient
    {
        $patient = Patient::factory()->for($nutritionist, 'nutritionist')->create($attributes);
        $weeks = count($history) * 3;

        foreach ($history as $i => [$weight, $waist]) {
            $consultation = Consultation::factory()->for($patient)->create([
                'consulted_at' => now()->subWeeks($weeks - $i * 3)->setTime(10, 0),
                'reason' => $i === 0 ? 'Primera consulta' : 'Seguimiento',
            ]);

            Measurement::factory()->for($consultation)->create([
                'weight_kg' => $weight,
                'height_cm' => $height,
                'waist_cm' => $waist,
                'hip_cm' => $waist + 12,
            ]);
        }

        return $patient;
    }
}
