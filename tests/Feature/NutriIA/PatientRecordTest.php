<?php

namespace Tests\Feature\NutriIA;

use App\Models\Consultation;
use App\Models\Food;
use App\Models\Measurement;
use App\Models\Patient;
use App\Models\User;
use Database\Seeders\FoodSeeder;
use Database\Seeders\SmaeSubgroupSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Alta de pacientes, expediente, consultas y mediciones. */
class PatientRecordTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
    }

    private function patient(array $attributes = []): Patient
    {
        return Patient::factory()->for($this->user, 'nutritionist')->create($attributes);
    }

    public function test_patient_requires_name_birth_date_and_sex(): void
    {
        Livewire::test('pages::patients.form')
            ->call('save')
            ->assertHasErrors(['name' => 'required', 'birth_date' => 'required', 'sex' => 'required']);
    }

    public function test_birth_date_cannot_be_in_the_future(): void
    {
        Livewire::test('pages::patients.form')
            ->set('name', 'Futuro')
            ->set('birth_date', now()->addYear()->toDateString())
            ->set('sex', 'M')
            ->call('save')
            ->assertHasErrors(['birth_date']);
    }

    public function test_patient_can_be_updated(): void
    {
        $patient = $this->patient(['name' => 'Antes', 'phone' => null]);

        Livewire::test('pages::patients.form', ['patient' => $patient])
            ->assertSet('phone', '')
            ->set('name', 'Después')
            ->set('is_vegetarian', true)
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('patients.show', $patient));

        $patient->refresh();
        $this->assertSame('Después', $patient->name);
        $this->assertTrue($patient->is_vegetarian);
    }

    public function test_record_page_shows_patient_and_latest_measurement(): void
    {
        $patient = $this->patient(['name' => 'María Pech']);
        $consultation = Consultation::factory()->for($patient)->create();
        Measurement::factory()->for($consultation)->create(['weight_kg' => 80, 'height_cm' => 160]);

        $this->get(route('patients.show', $patient))
            ->assertOk()
            ->assertSee('María Pech')
            ->assertSee('31.3')          // IMC = 80 / 1.6²
            ->assertSee('Obesidad grado I');
    }

    public function test_consultation_with_measurements_is_saved(): void
    {
        $patient = $this->patient();

        Livewire::test('pages::consultations.form', ['patient' => $patient])
            ->set('consulted_at', now()->format('Y-m-d\TH:i'))
            ->set('notes', 'Buen apego al plan.')
            ->set('weight_kg', '72.5')
            ->set('height_cm', '165')
            ->set('waist_cm', '84')
            ->set('hip_cm', '100')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('patients.show', $patient));

        $consultation = $patient->consultations()->with('measurement')->firstOrFail();
        $this->assertSame('Buen apego al plan.', $consultation->notes);
        $this->assertSame(72.5, $consultation->measurement->weight_kg);
        $this->assertSame(26.6, $consultation->measurement->bmi());
        $this->assertSame(0.84, $consultation->measurement->waistHipRatio());
    }

    public function test_weight_and_height_are_required(): void
    {
        Livewire::test('pages::consultations.form', ['patient' => $this->patient()])
            ->set('weight_kg', '')
            ->set('height_cm', '')
            ->call('save')
            ->assertHasErrors(['weight_kg' => 'required', 'height_cm' => 'required']);
    }

    public function test_new_consultation_reuses_last_height(): void
    {
        $patient = $this->patient();
        $old = Consultation::factory()->for($patient)->create(['consulted_at' => now()->subMonth()]);
        Measurement::factory()->for($old)->create(['height_cm' => 171.5]);

        Livewire::test('pages::consultations.form', ['patient' => $patient])
            ->assertSet('height_cm', '171.5')
            ->assertSet('reason', 'Seguimiento');
    }

    public function test_consultation_can_be_edited(): void
    {
        $patient = $this->patient();
        $consultation = Consultation::factory()->for($patient)->create();
        Measurement::factory()->for($consultation)->create(['weight_kg' => 90, 'height_cm' => 170]);

        Livewire::test('pages::consultations.form', ['patient' => $patient, 'consultation' => $consultation])
            ->assertSet('weight_kg', '90')
            ->set('weight_kg', '88.4')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(88.4, $consultation->measurement()->first()->weight_kg);
        $this->assertSame(1, Measurement::count());
    }

    public function test_bmi_categories(): void
    {
        $cases = [[50, 170, 'Bajo peso'], [65, 170, 'Peso normal'], [80, 170, 'Sobrepeso'], [125, 170, 'Obesidad grado III']];

        foreach ($cases as [$weight, $height, $category]) {
            $m = new Measurement(['weight_kg' => $weight, 'height_cm' => $height]);
            $this->assertSame($category, $m->bmiCategory(), "{$weight} kg / {$height} cm");
        }
    }

    public function test_excluded_food_can_be_added_and_removed(): void
    {
        $this->seed([SmaeSubgroupSeeder::class, FoodSeeder::class]);
        $patient = $this->patient();
        $peanut = Food::where('name', 'Cacahuate')->firstOrFail();

        $component = Livewire::test('pages::patients.show', ['patient' => $patient])
            ->call('selectFood', $peanut->id)
            ->set('reason', 'allergy')
            ->call('excludeFood')
            ->assertHasNoErrors()
            ->assertSee('Alergia: Cacahuate');

        $this->assertSame('allergy', $patient->excludedFoods()->first()->pivot->reason);

        $component->call('removeExcluded', $peanut->id);
        $this->assertSame(0, $patient->excludedFoods()->count());
    }

    public function test_deleted_patient_is_soft_deleted(): void
    {
        $patient = $this->patient();

        Livewire::test('pages::patients.show', ['patient' => $patient])
            ->call('deletePatient')
            ->assertRedirect(route('patients.index'));

        $this->assertSoftDeleted($patient);
    }
}
