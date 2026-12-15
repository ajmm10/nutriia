<?php

namespace Tests\Feature\NutriIA;

use App\Models\Consultation;
use App\Models\Food;
use App\Models\Measurement;
use App\Models\NutritionPlan;
use App\Models\Patient;
use App\Models\User;
use App\Nutrition\MenuBuilder;
use Database\Seeders\FoodSeeder;
use Database\Seeders\SmaeSubgroupSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Hoja imprimible del plan y resumen del paciente. */
class PlanPrintTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Patient $patient;

    private NutritionPlan $plan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([SmaeSubgroupSeeder::class, FoodSeeder::class]);

        $this->user = User::factory()->create(['name' => 'Ana Nutrióloga', 'professional_license' => '12345678']);
        $this->patient = Patient::factory()->for($this->user, 'nutritionist')->create([
            'name' => 'María Pech', 'sex' => 'F', 'birth_date' => '1990-03-14',
        ]);
        $consultation = Consultation::factory()->for($this->patient)->create();
        Measurement::factory()->for($consultation)->create(['weight_kg' => 80, 'height_cm' => 160]);

        $this->plan = $this->patient->nutritionPlans()->create([
            'consultation_id' => $consultation->id, 'weight_kg' => 80, 'height_cm' => 160, 'age_years' => 36,
            'formula' => 'mifflin_st_jeor', 'activity_factor' => 1.2, 'include_thermic_effect' => false,
            'bmr_kcal' => 1460.0, 'tdee_kcal' => 1752.0, 'kcal_adjustment' => -300, 'target_kcal' => 1452,
            'protein_pct' => 20, 'fat_pct' => 30, 'carbs_pct' => 50, 'status' => 'active',
            'notes' => 'Tomar 2 litros de agua al día.',
        ]);
        foreach ([['Desayuno', 'CER_SG', 2, 0], ['Desayuno', 'ACE', 1, 0], ['Comida', 'AOA_MB', 3, 1], ['Comida', 'VER', 2, 1]] as [$time, $code, $eq, $order]) {
            $this->plan->equivalents()->create(['meal_time' => $time, 'smae_subgroup_code' => $code, 'equivalents' => $eq, 'meal_order' => $order]);
        }
    }

    public function test_print_sheet_has_patient_summary_and_plan(): void
    {
        $this->actingAs($this->user)
            ->get(route('plans.print', [$this->patient, $this->plan]))
            ->assertOk()
            ->assertSee('Plan de alimentación')
            ->assertSee('María Pech')
            ->assertSee('Cédula profesional 12345678')
            ->assertSee('1,452 kcal')
            ->assertSee('31.3')                      // IMC de la última medición
            ->assertSee('Cereales sin grasa')
            ->assertSee('Grasas (con o sin proteína)')
            ->assertSee('Tomar 2 litros de agua al día.')
            ->assertSee('Imprimir o guardar PDF');
    }

    public function test_exchange_list_respects_excluded_foods(): void
    {
        $peanut = Food::where('name', 'Cacahuate')->firstOrFail();
        $this->patient->excludedFoods()->attach($peanut->id, ['reason' => 'allergy']);

        $html = $this->actingAs($this->user)->get(route('plans.print', [$this->patient, $this->plan]))->assertOk()->getContent();

        $this->assertStringContainsString('No consumir:', $html);
        $this->assertStringContainsString('Cacahuate (alergia)', $html);
        // En la lista de intercambio no aparece como opción.
        $this->assertStringNotContainsString('<li>Cacahuate:', $html);
    }

    public function test_vegetarian_exchange_list_has_no_meat(): void
    {
        $this->patient->update(['is_vegetarian' => true]);

        $response = $this->actingAs($this->user)->get(route('plans.print', [$this->patient, $this->plan]))->assertOk();

        $meatInPlan = Food::where('smae_subgroup_code', 'AOA_MB')->where('is_vegetarian', false)->pluck('name');
        foreach ($meatInPlan as $name) {
            $response->assertDontSee('<li>'.e($name).':', false);
        }
    }

    public function test_plan_page_has_print_button(): void
    {
        $this->actingAs($this->user)
            ->get(route('plans.show', [$this->patient, $this->plan]))
            ->assertSee(route('plans.print', [$this->patient, $this->plan]));
    }

    public function test_other_nutritionist_cannot_print(): void
    {
        $other = User::factory()->create();
        $ownPatient = Patient::factory()->for($other, 'nutritionist')->create();

        $this->actingAs($other)->get(route('plans.print', [$this->patient->id, $this->plan->id]))->assertNotFound();
        $this->actingAs($other)->get(route('plans.print', [$ownPatient->id, $this->plan->id]))->assertNotFound();
    }

    public function test_guest_is_redirected(): void
    {
        $this->get(route('plans.print', [$this->patient, $this->plan]))->assertRedirect(route('login'));
    }

    public function test_print_sheet_includes_the_menu_when_there_is_one(): void
    {
        $this->actingAs($this->user)->get(route('plans.print', [$this->patient, $this->plan]))->assertDontSee('Menú sugerido');

        MenuBuilder::createFor($this->plan);
        $menu = $this->plan->menus()->with('meals.items.food')->firstOrFail();
        $item = $menu->meals->first()->items->first();

        $this->actingAs($this->user)
            ->get(route('plans.print', [$this->patient, $this->plan]))
            ->assertOk()
            ->assertSee('Menú sugerido')
            ->assertSee($menu->meals->first()->dish_name)
            ->assertSee($item->food->name.' ('.$item->food->portionFor($item->equivalents).')');
    }
}
