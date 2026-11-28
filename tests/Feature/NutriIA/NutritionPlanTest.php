<?php

namespace Tests\Feature\NutriIA;

use App\Models\Consultation;
use App\Models\Measurement;
use App\Models\NutritionPlan;
use App\Models\Patient;
use App\Models\User;
use App\Nutrition\PlanTotals;
use Database\Seeders\SmaeSubgroupSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Sprint 3: gasto energético, macros y plan por equivalentes. */
class NutritionPlanTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Patient $patient;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(SmaeSubgroupSeeder::class);
        $this->user = User::factory()->create();
        $this->actingAs($this->user);

        $this->patient = Patient::factory()->for($this->user, 'nutritionist')->create([
            'sex' => 'F', 'birth_date' => now()->subYears(30)->subMonth()->toDateString(),
        ]);
        $consultation = Consultation::factory()->for($this->patient)->create();
        Measurement::factory()->for($consultation)->create(['weight_kg' => 70, 'height_cm' => 160]);
    }

    /** Plan de 1,445 kcal: el del caso 1 de la prueba de concepto. */
    private function fillGrid($component)
    {
        $grid = [
            0 => ['CER_SG' => 2, 'AOA_B' => 1, 'LEC_D' => 1, 'FRU' => 1, 'ACE_SP' => 1, 'VER' => 1],
            1 => ['FRU' => 1, 'ACE_CP' => 1],
            2 => ['VER' => 2, 'CER_SG' => 2, 'LEG' => 1, 'AOA_MB' => 2, 'ACE_SP' => 1],
            3 => ['LEC_D' => 1, 'FRU' => 1],
            4 => ['VER' => 1, 'CER_SG' => 2, 'AOA_MB' => 1, 'AOA_B' => 1, 'ACE_SP' => 1],
        ];
        foreach ($grid as $i => $codes) {
            foreach ($codes as $code => $eq) {
                $component->set("grid.$i.$code", (string) $eq);
            }
        }

        return $component;
    }

    public function test_energy_is_calculated_from_latest_measurement(): void
    {
        Livewire::test('pages::plans.form', ['patient' => $this->patient])
            ->assertSet('weight', 70.0)
            ->assertSet('age', 30)
            ->assertSee('1,391 kcal')     // GEB Mifflin 1390.7
            ->set('activity_factor', '1.375')
            ->assertSee('1,912 kcal')     // GET 1912.2
            ->set('kcal_adjustment', '-500')
            ->assertSee('1,412 kcal');    // meta
    }

    public function test_plan_is_saved_with_equivalents(): void
    {
        $component = Livewire::test('pages::plans.form', ['patient' => $this->patient])
            ->set('activity_factor', '1.375')
            ->set('kcal_adjustment', '-500');

        $this->fillGrid($component)
            ->call('save')
            ->assertHasNoErrors()
            ->assertDispatched('plan-progress:done');

        $plan = $this->patient->nutritionPlans()->with('equivalents')->firstOrFail();
        $this->assertSame('active', $plan->status);
        $this->assertSame('mifflin_st_jeor', $plan->formula);
        $this->assertSame(1390.7, $plan->bmr_kcal);
        $this->assertSame(1412.0, $plan->target_kcal);
        $this->assertSame(70.0, $plan->weight_kg);
        $this->assertSame(20, $plan->equivalents->count());
        $this->assertSame(['Desayuno', 'Colación matutina', 'Comida', 'Colación vespertina', 'Cena'],
            $plan->equivalents->pluck('meal_time')->unique()->values()->all());

        // Mismo total que la prueba de concepto calcula para el caso 1.
        $totals = $plan->totals();
        $this->assertSame(1445.0, $totals->kcal);
        $this->assertSame(3.0, $totals->bySubgroup['FRU']);
        $this->assertTrue(PlanTotals::isAdequate(PlanTotals::adequacy($totals->kcal, $plan->target_kcal)));
    }

    public function test_macros_must_add_up_to_100(): void
    {
        $component = Livewire::test('pages::plans.form', ['patient' => $this->patient])
            ->set('protein_pct', '25');

        $this->fillGrid($component)
            ->call('save')
            ->assertHasErrors(['protein_pct'])
            ->assertDispatched('plan-progress:error');

        $this->assertSame(0, NutritionPlan::count());
    }

    public function test_equivalents_must_be_multiples_of_half(): void
    {
        Livewire::test('pages::plans.form', ['patient' => $this->patient])
            ->set('grid.0.VER', '1.3')
            ->call('save')
            ->assertHasErrors(['grid.0.VER']);
    }

    public function test_empty_plan_is_rejected(): void
    {
        Livewire::test('pages::plans.form', ['patient' => $this->patient])
            ->call('save')
            ->assertHasErrors(['grid']);
    }

    public function test_new_plan_archives_the_previous_one(): void
    {
        foreach ([1, 2] as $_) {
            $this->fillGrid(Livewire::test('pages::plans.form', ['patient' => $this->patient]))->call('save')->assertHasNoErrors();
        }

        $this->assertSame(['active', 'archived'], $this->patient->nutritionPlans()->pluck('status')->all());
        $this->assertSame(1, $this->patient->activePlan()->count());
    }

    public function test_plan_can_be_copied_into_a_new_one(): void
    {
        $this->fillGrid(Livewire::test('pages::plans.form', ['patient' => $this->patient])->set('formula', 'owen'))->call('save');
        $source = $this->patient->nutritionPlans()->firstOrFail();

        $this->get(route('plans.create', $this->patient).'?desde='.$source->id)
            ->assertOk()
            ->assertSee('Owen');
    }

    public function test_manual_bmr_is_required_for_manual_formula(): void
    {
        $component = Livewire::test('pages::plans.form', ['patient' => $this->patient])
            ->set('formula', 'manual');

        $this->fillGrid($component)->call('save')->assertHasErrors(['manual_bmr']);
        $this->fillGrid($component)->set('manual_bmr', '1500')->call('save')->assertHasNoErrors();
        $this->assertSame(1500.0, NutritionPlan::firstOrFail()->bmr_kcal);
    }

    public function test_minor_patient_only_offers_manual_capture(): void
    {
        $teen = Patient::factory()->for($this->user, 'nutritionist')->create(['birth_date' => now()->subYears(15)->toDateString()]);

        Livewire::test('pages::plans.form', ['patient' => $teen])
            ->assertSet('formula', 'manual')
            ->assertSee('menor de 18 años')
            ->set('formula', 'mifflin_st_jeor')
            ->call('save')
            ->assertHasErrors(['formula']);
    }

    public function test_plan_without_measurements_cannot_use_equations(): void
    {
        $patient = Patient::factory()->for($this->user, 'nutritionist')->create();
        $component = Livewire::test('pages::plans.form', ['patient' => $patient])->assertSee('no tiene mediciones');

        $this->fillGrid($component)->call('save')->assertHasErrors(['formula']);
    }

    public function test_plan_pages_render_and_record_shows_active_plan(): void
    {
        $this->fillGrid(Livewire::test('pages::plans.form', ['patient' => $this->patient]))->call('save');
        $plan = NutritionPlan::firstOrFail();

        $this->get(route('plans.show', [$this->patient, $plan]))->assertOk()->assertSee('Equivalentes por tiempo de comida');
        $this->get(route('patients.show', $this->patient))->assertOk()->assertSee('Vigente');
    }

    public function test_cannot_see_plan_of_another_nutritionist(): void
    {
        $this->fillGrid(Livewire::test('pages::plans.form', ['patient' => $this->patient]))->call('save');
        $plan = NutritionPlan::firstOrFail();

        $other = User::factory()->create();
        $ownPatient = Patient::factory()->for($other, 'nutritionist')->create();

        $this->actingAs($other);
        $this->get(route('plans.show', [$this->patient->id, $plan->id]))->assertNotFound();
        $this->get(route('plans.show', [$ownPatient->id, $plan->id]))->assertNotFound();
        $this->get(route('plans.create', $this->patient->id))->assertNotFound();
        $this->assertFalse($other->can('view', $plan));
    }
}
