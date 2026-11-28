<?php

namespace Tests\Feature\NutriIA;

use App\Models\Consultation;
use App\Models\Food;
use App\Models\Measurement;
use App\Models\Menu;
use App\Models\Patient;
use App\Models\SmaeSubgroup;
use App\Models\User;
use App\Nutrition\DishCatalog;
use App\Nutrition\EquivalentSuggester;
use App\Nutrition\MenuBuilder;
use App\Nutrition\PlanTotals;
use Database\Seeders\FoodSeeder;
use Database\Seeders\SmaeSubgroupSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Botón "Crear plan con platillos": menú de platillos de Mérida armado con equivalentes del SMAE. */
class MenuBuilderTest extends TestCase
{
    use RefreshDatabase;

    private const MEALS = ['Desayuno', 'Colación matutina', 'Comida', 'Colación vespertina', 'Cena'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([SmaeSubgroupSeeder::class, FoodSeeder::class]);
    }

    /** Plan de 1,800 kcal con nombres de tiempo de comida como clave. */
    private function grid(): array
    {
        $suggested = EquivalentSuggester::suggest(1800, 20, 30, 50, self::MEALS, SmaeSubgroup::all()->keyBy('code'));
        $named = [];
        foreach (self::MEALS as $i => $time) {
            $named[$time] = $suggested[$i];
        }

        return $named;
    }

    private function patientWithMeasurement(array $attrs = []): Patient
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $patient = Patient::factory()->for($user, 'nutritionist')->create($attrs + [
            'sex' => 'F', 'birth_date' => now()->subYears(30)->subMonth()->toDateString(),
        ]);
        Measurement::factory()->for(Consultation::factory()->for($patient)->create())->create(['weight_kg' => 70, 'height_cm' => 160]);

        return $patient;
    }

    public function test_every_food_named_in_the_dish_catalog_exists_in_the_smae_catalog(): void
    {
        $catalog = Food::all()->keyBy('name');
        $names = [];
        foreach (DishCatalog::dishes() as $dish) {
            foreach ($dish['slots'] as $slot) {
                foreach ($slot['options'] as $code => $foods) {
                    foreach ($foods as $name) {
                        $names[$name] = $code;
                    }
                }
            }
        }
        foreach (DishCatalog::SIDES as $code => $foods) {
            foreach ($foods as $name) {
                $names[$name] = $code;
            }
        }

        foreach ($names as $name => $code) {
            $this->assertTrue($catalog->has($name), "«{$name}» no está en el catálogo SMAE");
            $this->assertSame($code, $catalog[$name]->smae_subgroup_code, "«{$name}» está en otro subgrupo");
        }
    }

    public function test_menu_adds_up_exactly_to_the_plan_equivalents(): void
    {
        $grid = $this->grid();
        $built = MenuBuilder::build($grid, Food::all(), [], false, 'yucateco');

        $this->assertSame([], $built['warnings']);
        $this->assertCount(count(self::MEALS), $built['meals']);

        $menuGrid = [];
        foreach ($built['meals'] as $meal) {
            $this->assertNotSame('', $meal['dish_name']);
            foreach ($meal['items'] as $item) {
                $menuGrid[$meal['meal_time']][$item['food']->smae_subgroup_code] = ($menuGrid[$meal['meal_time']][$item['food']->smae_subgroup_code] ?? 0) + $item['equivalents'];
            }
        }

        $this->assertEquals($grid, $menuGrid);
        $subgroups = SmaeSubgroup::all()->keyBy('code');
        $this->assertEqualsWithDelta(PlanTotals::fromGrid($grid, $subgroups)->kcal, PlanTotals::fromGrid($menuGrid, $subgroups)->kcal, 0.01);
    }

    public function test_yucatecan_patient_gets_yucatecan_dishes(): void
    {
        $dishes = collect(MenuBuilder::build($this->grid(), Food::all(), [], false, 'yucateco')['meals'])->pluck('dish_name')->implode(' | ');

        $this->assertMatchesRegularExpression('/panuchos|pibil|poc chuc|tikin xic|sopa de lima|salbutes|papadzules|ibes|motuleños|papaya|regional|jícama|cazón/i', $dishes);
    }

    public function test_excluded_foods_never_appear(): void
    {
        $excluded = Food::whereIn('name', ['Aguacate hass', 'Pavo', 'Muslo de pollo crudo sin piel', 'Papaya picada', 'Lechuga'])->pluck('id')->all();
        $built = MenuBuilder::build($this->grid(), Food::all(), $excluded, false, 'yucateco');

        foreach ($built['meals'] as $meal) {
            foreach ($meal['items'] as $item) {
                $this->assertNotContains($item['food']->id, $excluded, "{$item['food']->name} está excluido");
            }
        }
    }

    public function test_vegetarian_menu_has_no_meat_or_fish(): void
    {
        $built = MenuBuilder::build($this->grid(), Food::all(), [], true, 'yucateco');

        foreach ($built['meals'] as $meal) {
            foreach ($meal['items'] as $item) {
                $this->assertTrue($item['food']->is_vegetarian, "{$item['food']->name} no es vegetariano");
            }
        }
    }

    public function test_variants_give_different_menus_for_the_same_plan(): void
    {
        $names = fn (int $v) => collect(MenuBuilder::build($this->grid(), Food::all(), [], false, 'yucateco', $v)['meals'])->pluck('dish_name')->all();

        $this->assertNotSame($names(0), $names(1));
    }

    public function test_warns_when_exclusions_leave_a_group_without_foods(): void
    {
        $excluded = Food::where('smae_subgroup_code', 'LEC_D')->pluck('id')->all();
        $built = MenuBuilder::build($this->grid(), Food::all(), $excluded);

        $this->assertNotEmpty($built['warnings']);
    }

    public function test_portion_scales_the_smae_portion_by_equivalents(): void
    {
        $this->assertSame('1/2 taza', Food::where('name', 'Frijol cocido')->first()->portionFor(1));
        $this->assertSame('1 1/2 taza', Food::where('name', 'Frijol cocido')->first()->portionFor(3));
        $this->assertSame('1/2 taza', Food::where('name', 'Espagueti cocido')->first()->portionFor(1.5));
        $this->assertSame('100 g', Food::where('name', 'Masa de maíz (Yucatán)')->first()->portionFor(2.5));
    }

    public function test_crear_plan_con_platillos_saves_the_plan_and_the_menu(): void
    {
        $patient = $this->patientWithMeasurement(['region_preference' => 'yucateco']);

        Livewire::test('pages::plans.form', ['patient' => $patient])
            ->call('suggestEquivalents')
            ->call('save', true)
            ->assertHasNoErrors();

        $plan = $patient->nutritionPlans()->first();
        $this->assertNotNull($plan);
        $menu = $plan->menus()->with('meals.items')->first();
        $this->assertNotNull($menu);
        $this->assertSame('draft', $menu->status);
        $this->assertSame($plan->equivalents()->distinct('meal_time')->count('meal_time'), $menu->meals->count());
        $this->assertGreaterThan(0, $menu->meals->flatMap->items->count());
    }

    public function test_crear_plan_con_platillos_suggests_equivalents_when_the_table_is_empty(): void
    {
        $patient = $this->patientWithMeasurement();

        Livewire::test('pages::plans.form', ['patient' => $patient])
            ->call('save', true)
            ->assertHasNoErrors();

        $plan = $patient->nutritionPlans()->first();
        $this->assertNotNull($plan);
        $this->assertGreaterThan(0, $plan->equivalents()->count());
        $this->assertSame(1, Menu::count());
    }

    public function test_plain_save_does_not_create_a_menu(): void
    {
        $patient = $this->patientWithMeasurement();

        Livewire::test('pages::plans.form', ['patient' => $patient])
            ->call('suggestEquivalents')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(0, Menu::count());
    }

    public function test_plan_page_shows_the_menu_and_can_build_another(): void
    {
        $patient = $this->patientWithMeasurement(['region_preference' => 'yucateco']);
        Livewire::test('pages::plans.form', ['patient' => $patient])->call('save', true);
        $plan = $patient->nutritionPlans()->first();

        $this->get(route('plans.show', [$patient, $plan]))
            ->assertOk()
            ->assertSee('Menú de platillos')
            ->assertSee('Generar otro menú');

        Livewire::test('pages::plans.show', ['patient' => $patient, 'plan' => $plan])->call('buildMenu');
        $this->assertSame(1, $plan->menus()->count(), 'el borrador anterior se reemplaza');
    }

    public function test_another_nutritionists_plan_cannot_get_a_menu(): void
    {
        $patient = $this->patientWithMeasurement();
        Livewire::test('pages::plans.form', ['patient' => $patient])->call('save', true);
        $plan = $patient->nutritionPlans()->first();

        $this->actingAs(User::factory()->create());
        $this->get(route('plans.show', [$patient, $plan]))->assertNotFound();
    }
}
