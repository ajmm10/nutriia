<?php

namespace Tests\Feature\NutriIA;

use App\Models\AiGeneration;
use App\Models\Food;
use App\Models\Menu;
use App\Models\MenuItem;
use App\Models\NutritionPlan;
use App\Models\Patient;
use App\Models\User;
use App\Nutrition\Ai\AiMenuGenerator;
use App\Nutrition\Ai\MenuValidator;
use Database\Seeders\FoodSeeder;
use Database\Seeders\SmaeSubgroupSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

/** Fase 2: proponer, revisar, ajustar y aprobar el menú con IA (proveedor simulado; nunca la API real). */
class AiMenuReviewTest extends TestCase
{
    use RefreshDatabase;

    private const GRID = [
        'Desayuno' => ['CER_SG' => 2, 'AOA' => 1, 'FRU' => 1],
        'Comida' => ['CER_SG' => 2, 'AOA_B' => 2, 'VER' => 2, 'ACE_SP' => 1, 'LEG' => 1],
        'Cena' => ['CER' => 1.5, 'LEC' => 1, 'VER' => 1],
    ];

    private User $user;

    private Patient $patient;

    private NutritionPlan $plan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([SmaeSubgroupSeeder::class, FoodSeeder::class]);
        config(['nutriia.ai_provider' => 'simulated', 'nutriia.simulated_fail_first' => false]);

        $this->user = User::factory()->create();
        $this->actingAs($this->user);
        [$this->patient, $this->plan] = $this->makePlan($this->user);
    }

    /** @return array{0: Patient, 1: NutritionPlan} */
    private function makePlan(User $owner, array $patientAttrs = [], array $grid = self::GRID): array
    {
        $patient = Patient::factory()->for($owner, 'nutritionist')->create($patientAttrs + [
            'sex' => 'F', 'birth_date' => now()->subYears(30)->toDateString(),
        ]);
        $plan = NutritionPlan::create([
            'patient_id' => $patient->id, 'activity_factor' => 1.375, 'bmr_kcal' => 1400, 'tdee_kcal' => 1900,
            'target_kcal' => 1600, 'protein_pct' => 20, 'fat_pct' => 30, 'carbs_pct' => 50, 'age_years' => 30,
        ]);
        $order = 0;
        foreach ($grid as $time => $codes) {
            foreach ($codes as $code => $eq) {
                $plan->equivalents()->create(['meal_time' => $time, 'smae_subgroup_code' => $code, 'equivalents' => $eq, 'meal_order' => $order]);
            }
            $order++;
        }

        return [$patient, $plan->fresh()];
    }

    private function aiMenu(?NutritionPlan $plan = null): Menu
    {
        return app(AiMenuGenerator::class)->generate($plan ?? $this->plan)->menu->load('meals.items.food');
    }

    private function review(Menu $menu)
    {
        return Livewire::test('pages::menus.review', ['patient' => $this->patient, 'plan' => $this->plan, 'menu' => $menu]);
    }

    /** Primer alimento del menú en un tiempo y subgrupo dados. */
    private function itemOf(Menu $menu, string $time, array $codes): MenuItem
    {
        return $menu->meals->firstWhere('meal_time', $time)->items
            ->first(fn (MenuItem $i) => in_array($i->food->smae_subgroup_code, $codes, true));
    }

    // ───────── Botón en el plan ─────────

    public function test_propose_ai_menu_creates_a_draft_and_dispatches_the_review_url(): void
    {
        $component = Livewire::test('pages::plans.show', ['patient' => $this->patient, 'plan' => $this->plan])
            ->call('proposeAiMenu');

        $menu = Menu::sole();
        $this->assertSame('ai', $menu->origin);
        $this->assertSame('draft', $menu->status);
        $this->assertSame(1, AiGeneration::count());
        $component->assertDispatched('plan-progress:done',
            message: 'Menú listo para tu revisión',
            url: route('menus.review', [$this->patient, $this->plan, $menu]),
        );
    }

    public function test_provider_failure_dispatches_an_error_and_creates_no_menu(): void
    {
        config(['nutriia.ai_provider' => 'anthropic', 'nutriia.anthropic_key' => 'llave-de-prueba']);
        Http::fake(['api.anthropic.com/*' => Http::response(['type' => 'error'], 500)]);

        Livewire::test('pages::plans.show', ['patient' => $this->patient, 'plan' => $this->plan])
            ->call('proposeAiMenu')
            ->assertDispatched('plan-progress:error', message: 'El servicio de IA no está disponible en este momento. Intenta de nuevo más tarde.')
            ->assertNotDispatched('plan-progress:done');

        $this->assertSame(0, Menu::count());
        $this->assertSame(1, AiGeneration::count());
    }

    public function test_an_invalid_menu_after_the_retry_is_not_saved_and_reports_the_errors(): void
    {
        config(['nutriia.ai_provider' => 'anthropic', 'nutriia.anthropic_key' => 'llave-de-prueba']);
        Http::fake(['api.anthropic.com/*' => Http::response([
            'content' => [['type' => 'tool_use', 'id' => 'toolu_1', 'name' => 'entregar_menu', 'input' => ['tiempos' => []]]],
            'usage' => ['input_tokens' => 10, 'output_tokens' => 5],
        ])]);

        Livewire::test('pages::plans.show', ['patient' => $this->patient, 'plan' => $this->plan])
            ->call('proposeAiMenu')
            ->assertDispatched('plan-progress:error', fn ($name, $params) => str_contains($params['message'], 'No se guardó nada')
                && str_contains($params['message'], 'Falta el tiempo «Desayuno»'));

        $this->assertSame(0, Menu::count());
    }

    public function test_plan_page_lists_the_menus_with_origin_and_status(): void
    {
        $this->aiMenu();
        Livewire::test('pages::plans.show', ['patient' => $this->patient, 'plan' => $this->plan])->call('buildMenu');

        $this->get(route('plans.show', [$this->patient, $this->plan]))
            ->assertOk()
            ->assertSee('Proponer menú con IA')
            ->assertSee('Generar otro menú')
            ->assertSeeInOrder(['Origen', 'Platillos', 'Borrador', 'IA', 'Borrador'])
            ->assertSee('Revisar');
    }

    public function test_dish_menu_builder_no_longer_deletes_ai_drafts(): void
    {
        $ai = $this->aiMenu();
        $page = Livewire::test('pages::plans.show', ['patient' => $this->patient, 'plan' => $this->plan]);

        $page->call('buildMenu')->call('buildMenu');

        $this->assertNotNull(Menu::find($ai->id), 'el borrador de IA sigue ahí');
        $this->assertSame(1, $this->plan->menus()->where('origin', 'auto')->count(), 'solo reemplaza su propio borrador');
        $this->assertSame(2, $this->plan->menus()->count());
    }

    // ───────── Pantalla de revisión ─────────

    public function test_review_page_shows_dishes_foods_portions_and_badge(): void
    {
        $menu = $this->aiMenu();
        $meal = $menu->meals->first();
        $item = $meal->items->first();

        $this->get(route('menus.review', [$this->patient, $this->plan, $menu]))
            ->assertOk()
            ->assertSee('Borrador generado con IA')
            ->assertSee($meal->meal_time)
            ->assertSee($meal->dish_name)
            ->assertSee($item->food->name)
            ->assertSee($item->food->portionFor($item->equivalents))
            ->assertSee('Menú contra la meta')
            ->assertSee('Aprobar menú');
    }

    public function test_change_only_offers_valid_foods_of_the_same_code_and_marks_the_menu_as_edited(): void
    {
        $menu = $this->aiMenu();
        $item = $this->itemOf($menu, 'Desayuno', ['AOA_MB', 'AOA_B', 'AOA_M', 'AOA_A']);
        $page = $this->review($menu)->call('startChange', $item->id);

        $options = $page->instance()->optionsFor($item);
        $this->assertNotEmpty($options);
        foreach ($options as $food) {
            $this->assertContains($food->smae_subgroup_code, ['AOA_MB', 'AOA_B', 'AOA_M', 'AOA_A'], "{$food->name} no es del grupo AOA");
            $this->assertNotSame($item->food_id, $food->id);
        }

        // Un alimento de otro grupo se rechaza.
        $tortilla = Food::where('name', 'Tortilla de maíz')->first();
        $page->set('replacement', $tortilla->id)->call('applyChange')->assertHasErrors('replacement');
        $this->assertSame($item->food_id, $item->fresh()->food_id);
        $this->assertFalse($menu->fresh()->edited_after_ai);

        // Uno del mismo grupo combinado (huevo, AOA_M) se acepta y conserva los equivalentes.
        $huevo = Food::where('name', 'Huevo entero fresco')->first();
        $page->set('replacement', $huevo->id)->call('applyChange')->assertHasNoErrors();

        $item->refresh();
        $this->assertSame($huevo->id, $item->food_id);
        $this->assertEquals(1, $item->equivalents);
        $this->assertTrue($menu->fresh()->edited_after_ai);
        $this->assertTrue(MenuValidator::forPlan($this->plan)->validateMenu($menu->fresh())->valid);
    }

    public function test_change_does_not_offer_excluded_foods_or_meat_to_a_vegetarian(): void
    {
        [$this->patient, $this->plan] = $this->makePlan($this->user, ['is_vegetarian' => true], ['Comida' => ['AOA' => 2, 'CER_SG' => 2]]);
        $queso = Food::where('name', 'Queso panela')->first();
        $this->patient->excludedFoods()->attach($queso->id, ['reason' => 'intolerance']);
        $menu = $this->aiMenu($this->plan);
        $item = $this->itemOf($menu, 'Comida', ['AOA_MB', 'AOA_B', 'AOA_M', 'AOA_A']);

        $options = $this->review($menu)->call('startChange', $item->id)->instance()->optionsFor($item);

        $this->assertNotEmpty($options);
        $this->assertNotContains($queso->id, $options->pluck('id'));
        foreach ($options as $food) {
            $this->assertTrue($food->is_vegetarian, "{$food->name} no es vegetariano");
        }
    }

    public function test_dish_name_can_be_edited_and_marks_the_menu_as_edited(): void
    {
        $menu = $this->aiMenu();
        $meal = $menu->meals->first();

        $this->review($menu)
            ->set("dishNames.{$meal->id}", 'Huevos motuleños de la casa')
            ->call('saveDish', $meal->id)
            ->assertHasNoErrors();

        $this->assertSame('Huevos motuleños de la casa', $meal->fresh()->dish_name);
        $this->assertTrue($menu->fresh()->edited_after_ai);
    }

    public function test_an_invalid_menu_shows_the_errors_and_cannot_be_approved(): void
    {
        $menu = $this->aiMenu();
        $menu->meals->first()->items->first()->update(['equivalents' => 5]);

        $this->review($menu)
            ->assertSee('no se puede aprobar')
            ->call('approve')
            ->assertHasErrors('approve');

        $this->assertSame('draft', $menu->fresh()->status);
        $this->assertNull($menu->fresh()->approved_at);
    }

    public function test_approve_sets_status_and_date_and_the_menu_becomes_read_only(): void
    {
        $menu = $this->aiMenu();
        $item = $menu->meals->first()->items->first();

        $page = $this->review($menu)->call('approve')->assertHasNoErrors();

        $menu->refresh();
        $this->assertSame('approved', $menu->status);
        $this->assertNotNull($menu->approved_at);
        $this->assertFalse($menu->edited_after_ai);
        $page->assertSee('Aprobado el')->assertSee('Imprimir plan')->assertDontSee('Aprobar menú');

        $this->review($menu)->call('startChange', $item->id)->assertForbidden();
        $this->review($menu)->call('approve')->assertForbidden();
        $this->review($menu)->call('discard')->assertForbidden();
        $this->assertNotNull(Menu::find($menu->id));
    }

    public function test_discard_deletes_the_draft_and_returns_to_the_plan(): void
    {
        $menu = $this->aiMenu();

        $this->review($menu)->call('discard')->assertRedirect(route('plans.show', [$this->patient, $this->plan]));

        $this->assertNull(Menu::find($menu->id));
    }

    public function test_another_nutritionist_gets_404_even_with_their_own_patient_in_the_url(): void
    {
        $menu = $this->aiMenu();
        $other = User::factory()->create();
        [$otherPatient, $otherPlan] = $this->makePlan($other);

        $this->actingAs($other);
        $this->get(route('menus.review', [$this->patient, $this->plan, $menu]))->assertNotFound();
        $this->get(route('menus.review', [$otherPatient, $this->plan, $menu]))->assertNotFound();
        $this->get(route('menus.review', [$otherPatient, $otherPlan, $menu]))->assertNotFound();

        // Y el dueño tampoco puede abrir un menú bajo un plan al que no pertenece.
        $this->actingAs($this->user);
        [, $secondPlan] = $this->makePlan($this->user);
        $this->get(route('menus.review', [$this->patient, $secondPlan, $menu]))->assertNotFound();
    }

    // ───────── Impresión ─────────

    public function test_print_uses_the_latest_approved_menu_and_marks_drafts(): void
    {
        $approved = $this->aiMenu();
        $approved->meals->first()->update(['dish_name' => 'Platillo aprobado']);
        $approved->update(['status' => 'approved', 'approved_at' => now()->subDay()]);
        $draft = $this->aiMenu();
        $draft->meals->first()->update(['dish_name' => 'Platillo en borrador']);

        $this->get(route('plans.print', [$this->patient, $this->plan]))
            ->assertOk()
            ->assertSee('Platillo aprobado')
            ->assertDontSee('Platillo en borrador')
            ->assertDontSee('Borrador, sin aprobar');

        $approved->delete();

        $this->get(route('plans.print', [$this->patient, $this->plan]))
            ->assertOk()
            ->assertSee('Menú sugerido')
            ->assertSee('Platillo en borrador')
            ->assertSee('Borrador, sin aprobar');
    }
}
