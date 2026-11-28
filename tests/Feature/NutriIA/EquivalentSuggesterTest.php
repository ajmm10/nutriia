<?php

namespace Tests\Feature\NutriIA;

use App\Models\Consultation;
use App\Models\Measurement;
use App\Models\Patient;
use App\Models\SmaeSubgroup;
use App\Models\User;
use App\Nutrition\EquivalentSuggester;
use App\Nutrition\PlanTotals;
use Database\Seeders\SmaeSubgroupSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Botón "Sugerir equivalentes": reparte la meta de kcal y macros entre los tiempos de comida. */
class EquivalentSuggesterTest extends TestCase
{
    use RefreshDatabase;

    private const MEALS = ['Desayuno', 'Colación matutina', 'Comida', 'Colación vespertina', 'Cena'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(SmaeSubgroupSeeder::class);
    }

    private function suggest(float $kcal, array $pct = [20, 30, 50], bool $vegetarian = false): array
    {
        return EquivalentSuggester::suggest($kcal, $pct[0], $pct[1], $pct[2], self::MEALS, SmaeSubgroup::all()->keyBy('code'), $vegetarian);
    }

    public function test_suggestion_is_close_to_the_energy_and_macro_goals(): void
    {
        foreach ([1400, 1800, 2200] as $kcal) {
            $totals = PlanTotals::fromGrid($this->suggest($kcal), SmaeSubgroup::all()->keyBy('code'));
            $goal = PlanTotals::macroGrams($kcal, 20, 30, 50);

            $this->assertEqualsWithDelta($kcal, $totals->kcal, $kcal * 0.08, "kcal para $kcal");
            $this->assertEqualsWithDelta($goal['protein'], $totals->protein, $goal['protein'] * 0.15, "proteína para $kcal");
            $this->assertEqualsWithDelta($goal['carbs'], $totals->carbs, $goal['carbs'] * 0.15, "hidratos para $kcal");
        }
    }

    public function test_every_value_is_a_multiple_of_half_and_has_one_slot_per_meal(): void
    {
        $grid = $this->suggest(1800);

        $this->assertCount(count(self::MEALS), $grid);
        foreach ($grid as $codes) {
            foreach ($codes as $value) {
                $this->assertSame(0.0, fmod((float) $value * 2, 1.0));
                $this->assertGreaterThan(0, (float) $value);
            }
        }
    }

    public function test_vegetables_and_fruit_are_never_missing_and_meat_goes_to_main_meals(): void
    {
        $grid = $this->suggest(1800);
        $totals = PlanTotals::fromGrid($grid, SmaeSubgroup::all()->keyBy('code'));

        $this->assertGreaterThanOrEqual(3, $totals->bySubgroup['VER']);
        $this->assertGreaterThanOrEqual(2, $totals->bySubgroup['FRU']);
        $this->assertArrayNotHasKey('AOA_B', $grid[1], 'sin carne en la colación matutina');
        $this->assertArrayNotHasKey('AOA_B', $grid[3], 'sin carne en la colación vespertina');
    }

    public function test_vegetarian_patient_gets_no_animal_protein(): void
    {
        $totals = PlanTotals::fromGrid($this->suggest(1800, vegetarian: true), SmaeSubgroup::all()->keyBy('code'));

        $this->assertArrayNotHasKey('AOA_B', $totals->bySubgroup);
        $this->assertGreaterThanOrEqual(1, $totals->bySubgroup['LEG']);
    }

    public function test_custom_meal_times_still_receive_the_full_daily_total(): void
    {
        $subgroups = SmaeSubgroup::all()->keyBy('code');
        $three = EquivalentSuggester::suggest(1800, 20, 30, 50, ['Desayuno', 'Comida', 'Cena'], $subgroups);
        $five = $this->suggest(1800);

        $this->assertEqualsWithDelta(
            PlanTotals::fromGrid($five, $subgroups)->kcal,
            PlanTotals::fromGrid($three, $subgroups)->kcal,
            1,
        );
    }

    public function test_zero_target_returns_nothing(): void
    {
        $this->assertSame([], $this->suggest(0));
    }

    public function test_button_fills_the_grid_in_the_plan_form(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $patient = Patient::factory()->for($user, 'nutritionist')->create([
            'sex' => 'F', 'birth_date' => now()->subYears(30)->subMonth()->toDateString(),
        ]);
        Measurement::factory()->for(Consultation::factory()->for($patient)->create())->create(['weight_kg' => 70, 'height_cm' => 160]);

        $component = Livewire::test('pages::plans.form', ['patient' => $patient])
            ->assertSee('Sugerir equivalentes')
            ->call('suggestEquivalents')
            ->assertHasNoErrors();

        $totals = PlanTotals::fromGrid($component->get('grid'), SmaeSubgroup::all()->keyBy('code'));
        $this->assertEqualsWithDelta($component->get('target'), $totals->kcal, $component->get('target') * 0.08);

        // Lo sugerido se puede guardar tal cual.
        $component->call('save')->assertHasNoErrors();
    }

    public function test_button_refuses_when_macros_do_not_add_up_to_100(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $patient = Patient::factory()->for($user, 'nutritionist')->create(['birth_date' => now()->subYears(30)->toDateString()]);
        Measurement::factory()->for(Consultation::factory()->for($patient)->create())->create(['weight_kg' => 70, 'height_cm' => 160]);

        Livewire::test('pages::plans.form', ['patient' => $patient])
            ->set('protein_pct', '10')
            ->call('suggestEquivalents')
            ->assertHasErrors('grid')
            ->assertSet('grid', []);
    }
}
