<?php

namespace Tests\Feature\NutriIA;

use App\Models\Consultation;
use App\Models\Measurement;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Requisito central del sprint 2: cada nutriólogo solo ve y modifica a sus pacientes.
 */
class PatientIsolationTest extends TestCase
{
    use RefreshDatabase;

    private User $ana;

    private User $luis;

    private Patient $patientOfLuis;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ana = User::factory()->create();
        $this->luis = User::factory()->create();

        Patient::factory()->for($this->ana, 'nutritionist')->create(['name' => 'Paciente de Ana']);
        $this->patientOfLuis = Patient::factory()->for($this->luis, 'nutritionist')->create(['name' => 'Paciente de Luis']);
    }

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get(route('patients.index'))->assertRedirect(route('login'));
    }

    public function test_list_only_shows_own_patients(): void
    {
        $this->actingAs($this->ana)
            ->get(route('patients.index'))
            ->assertOk()
            ->assertSee('Paciente de Ana')
            ->assertDontSee('Paciente de Luis');
    }

    public function test_global_scope_filters_queries(): void
    {
        $this->actingAs($this->ana);

        $this->assertSame(['Paciente de Ana'], Patient::pluck('name')->all());
        $this->assertNull(Patient::find($this->patientOfLuis->id));
    }

    public function test_cannot_open_another_nutritionists_record(): void
    {
        $this->actingAs($this->ana)
            ->get(route('patients.show', $this->patientOfLuis->id))
            ->assertNotFound();
    }

    public function test_cannot_edit_another_nutritionists_patient(): void
    {
        $this->actingAs($this->ana)
            ->get(route('patients.edit', $this->patientOfLuis->id))
            ->assertNotFound();
    }

    public function test_cannot_add_consultation_to_another_nutritionists_patient(): void
    {
        $this->actingAs($this->ana)
            ->get(route('consultations.create', $this->patientOfLuis->id))
            ->assertNotFound();
    }

    public function test_cannot_open_consultation_through_own_patient_url(): void
    {
        // Intento de "brincar" a la consulta de otro usuando la URL de un paciente propio.
        $own = Patient::factory()->for($this->ana, 'nutritionist')->create();
        $foreign = Consultation::factory()->for($this->patientOfLuis)->create();

        $this->actingAs($this->ana)
            ->get(route('consultations.edit', [$own->id, $foreign->id]))
            ->assertNotFound();
    }

    public function test_policy_denies_foreign_patient_even_without_scope(): void
    {
        $this->assertFalse($this->ana->can('view', $this->patientOfLuis));
        $this->assertFalse($this->ana->can('update', $this->patientOfLuis));
        $this->assertTrue($this->luis->can('view', $this->patientOfLuis));
    }

    public function test_new_patient_is_assigned_to_logged_in_nutritionist(): void
    {
        $this->actingAs($this->ana);

        Livewire::test('pages::patients.form')
            ->set('name', 'Nuevo Paciente')
            ->set('birth_date', '1995-05-10')
            ->set('sex', 'F')
            ->call('save')
            ->assertHasNoErrors();

        $patient = Patient::withoutGlobalScopes()->where('name', 'Nuevo Paciente')->firstOrFail();
        $this->assertSame($this->ana->id, $patient->nutritionist_id);
    }

    public function test_dashboard_counts_only_own_data(): void
    {
        $consultation = Consultation::factory()->for($this->patientOfLuis)->create(['consulted_at' => now()]);
        Measurement::factory()->for($consultation)->create();

        $this->actingAs($this->ana)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('Paciente de Luis');
    }
}
