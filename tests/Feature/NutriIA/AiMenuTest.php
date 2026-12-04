<?php

namespace Tests\Feature\NutriIA;

use App\Models\AiGeneration;
use App\Models\Food;
use App\Models\Menu;
use App\Models\NutritionPlan;
use App\Models\Patient;
use App\Models\User;
use App\Nutrition\Ai\AiMenuException;
use App\Nutrition\Ai\AiMenuGenerator;
use App\Nutrition\Ai\MenuPrompt;
use App\Nutrition\Ai\MenuValidator;
use App\Nutrition\Ai\Providers\SimulatedProvider;
use Database\Seeders\FoodSeeder;
use Database\Seeders\SmaeSubgroupSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Fase 1: menú con IA (validador, prompt, proveedores y generador). Nunca llama a la API real. */
class AiMenuTest extends TestCase
{
    use RefreshDatabase;

    /** Plan de prueba con subgrupos simples, grupos combinados (AOA, CER, LEC) y varios tiempos. */
    private const GRID = [
        'Desayuno' => ['CER_SG' => 2, 'AOA' => 1, 'FRU' => 1],
        'Comida' => ['CER_SG' => 2, 'AOA_B' => 2, 'VER' => 2, 'ACE_SP' => 1, 'LEG' => 1],
        'Cena' => ['CER' => 1.5, 'LEC' => 1, 'VER' => 1],
    ];

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([SmaeSubgroupSeeder::class, FoodSeeder::class]);
        config(['nutriia.ai_provider' => 'simulated', 'nutriia.simulated_fail_first' => false]);
    }

    private function plan(array $patientAttrs = [], array $grid = self::GRID): NutritionPlan
    {
        $this->user = User::factory()->create();
        $patient = Patient::factory()->for($this->user, 'nutritionist')->create($patientAttrs + [
            'name' => 'Rosa María Canché Pech',
            'email' => 'rosa.canche@example.com',
            'phone' => '9991234567',
            'medical_history' => 'Hipotiroidismo diagnosticado en 2019',
            'sex' => 'F',
            'birth_date' => now()->subYears(34)->toDateString(),
            'goal' => 'Bajar de peso',
        ]);
        $plan = NutritionPlan::create([
            'patient_id' => $patient->id, 'activity_factor' => 1.375, 'bmr_kcal' => 1400, 'tdee_kcal' => 1900,
            'target_kcal' => 1600, 'protein_pct' => 20, 'fat_pct' => 30, 'carbs_pct' => 50, 'age_years' => 34,
        ]);
        $order = 0;
        foreach ($grid as $time => $codes) {
            foreach ($codes as $code => $eq) {
                $plan->equivalents()->create(['meal_time' => $time, 'smae_subgroup_code' => $code, 'equivalents' => $eq, 'meal_order' => $order]);
            }
            $order++;
        }

        return $plan->fresh();
    }

    private function food(string $name): Food
    {
        return Food::where('name', $name)->firstOrFail();
    }

    /** Menú válido armado por el proveedor simulado. */
    private function validMenu(NutritionPlan $plan): array
    {
        return (new SimulatedProvider(MenuValidator::forPlan($plan)))->start('', '')->menu;
    }

    /** Índice del primer alimento de un tiempo que pertenece a alguno de los subgrupos dados. */
    private function itemIndex(array $menu, int $meal, array $codes): int
    {
        foreach ($menu['tiempos'][$meal]['alimentos'] as $i => $item) {
            if (in_array(Food::find($item['id'])->smae_subgroup_code, $codes, true)) {
                return $i;
            }
        }
        $this->fail('No hay alimento de '.implode(', ', $codes));
    }

    private function anthropicResponse(?array $menu, string $text = ''): array
    {
        $content = [];
        if ($text !== '') {
            $content[] = ['type' => 'text', 'text' => $text];
        }
        if ($menu !== null) {
            $content[] = ['type' => 'tool_use', 'id' => 'toolu_'.uniqid(), 'name' => 'entregar_menu', 'input' => $menu];
        }

        return [
            'id' => 'msg_test', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-sonnet-5-5',
            'content' => $content, 'stop_reason' => $menu ? 'tool_use' : 'end_turn',
            'usage' => ['input_tokens' => 3000, 'output_tokens' => 600],
        ];
    }

    private function useAnthropic(): void
    {
        config(['nutriia.ai_provider' => 'anthropic', 'nutriia.anthropic_key' => 'llave-de-prueba', 'nutriia.anthropic_model' => 'claude-sonnet-5-5']);
    }

    // ───────── Validador ─────────

    public function test_validator_accepts_a_correct_menu_with_combined_groups_and_free_foods(): void
    {
        $plan = $this->plan();
        $menu = $this->validMenu($plan);
        // Desayuno: el grupo combinado AOA acepta un alimento de AOA_M (huevo); se agrega un alimento libre.
        $menu['tiempos'][0]['alimentos'][$this->itemIndex($menu, 0, ['AOA_MB', 'AOA_B', 'AOA_M', 'AOA_A'])] = ['id' => $this->food('Huevo entero fresco')->id, 'equivalentes' => 1];
        $menu['tiempos'][0]['alimentos'][] = ['id' => $this->food('Café sin azúcar')->id, 'equivalentes' => 1];
        // Cena: CER (combinado) repartido entre un cereal sin grasa y uno con grasa.
        $menu['tiempos'][2]['alimentos'][$this->itemIndex($menu, 2, ['CER_SG', 'CER_CG'])] = ['id' => $this->food('Tortilla de maíz')->id, 'equivalentes' => 1];
        $menu['tiempos'][2]['alimentos'][] = ['id' => Food::where('smae_subgroup_code', 'CER_CG')->first()->id, 'equivalentes' => 0.5];

        $result = MenuValidator::forPlan($plan)->validate($menu);

        $this->assertTrue($result->valid, implode("\n", $result->errors));
        $this->assertSame([], $result->errors);
        $this->assertGreaterThan(0, $result->kcal);
        $this->assertGreaterThan(0, $result->protein);
    }

    public function test_validator_detects_an_invented_food_id(): void
    {
        $plan = $this->plan();
        $menu = $this->validMenu($plan);
        $menu['tiempos'][1]['alimentos'][0]['id'] = 99999;

        $result = MenuValidator::forPlan($plan)->validate($menu);

        $this->assertFalse($result->valid);
        $this->assertStringContainsString('alimento inventado', implode(' ', $result->errors));
    }

    public function test_validator_detects_an_excluded_food(): void
    {
        $plan = $this->plan();
        $pavo = $this->food('Pavo');
        $plan->patient->excludedFoods()->attach($pavo->id, ['reason' => 'allergy']);
        $menu = $this->validMenu($plan);
        $comida = collect($menu['tiempos'])->search(fn ($m) => $m['tiempo'] === 'Comida');
        foreach ($menu['tiempos'][$comida]['alimentos'] as $i => $item) {
            if (Food::find($item['id'])->smae_subgroup_code === 'AOA_B') {
                $menu['tiempos'][$comida]['alimentos'][$i]['id'] = $pavo->id;
            }
        }

        $result = MenuValidator::forPlan($plan)->validate($menu);

        $this->assertFalse($result->valid);
        $this->assertContains('Comida: «Pavo» (id '.$pavo->id.') está excluido para este paciente.', $result->errors);
    }

    public function test_validator_detects_meat_in_a_vegetarian_menu(): void
    {
        $plan = $this->plan(['is_vegetarian' => true], ['Comida' => ['AOA_B' => 1, 'CER_SG' => 1]]);
        $menu = ['tiempos' => [['tiempo' => 'Comida', 'platillo' => 'Tacos de pavo', 'alimentos' => [
            ['id' => $this->food('Pavo')->id, 'equivalentes' => 1],
            ['id' => $this->food('Tortilla de maíz')->id, 'equivalentes' => 1],
        ]]]];

        $result = MenuValidator::forPlan($plan)->validate($menu);

        $this->assertFalse($result->valid);
        $this->assertStringContainsString('no es vegetariano', implode(' ', $result->errors));
    }

    public function test_validator_detects_a_wrong_sum_with_a_specific_message(): void
    {
        $plan = $this->plan([], ['Comida' => ['CER_SG' => 2, 'VER' => 1]]);
        $menu = ['tiempos' => [['tiempo' => 'Comida', 'platillo' => 'Arroz con jitomate', 'alimentos' => [
            ['id' => $this->food('Tortilla de maíz')->id, 'equivalentes' => 1.5],
            ['id' => $this->food('Jitomate bola')->id, 'equivalentes' => 1],
        ]]]];

        $result = MenuValidator::forPlan($plan)->validate($menu);

        $this->assertFalse($result->valid);
        $this->assertContains('Comida: Cereales sin grasa [CER_SG] suma 1.5 equivalentes; el plan pide 2.', $result->errors);
    }

    public function test_validator_rejects_a_subgroup_the_meal_does_not_have(): void
    {
        $plan = $this->plan([], ['Desayuno' => ['CER_SG' => 1]]);
        $azucar = Food::where('smae_subgroup_code', 'AZU_SG')->first();
        $menu = ['tiempos' => [['tiempo' => 'Desayuno', 'platillo' => 'Tortilla', 'alimentos' => [
            ['id' => $this->food('Tortilla de maíz')->id, 'equivalentes' => 1],
            ['id' => $azucar->id, 'equivalentes' => 1],
        ]]]];

        $result = MenuValidator::forPlan($plan)->validate($menu);

        $this->assertFalse($result->valid);
        $this->assertStringContainsString('que el plan no tiene en este tiempo', implode(' ', $result->errors));
    }

    public function test_validator_rejects_equivalents_that_are_not_multiples_of_half(): void
    {
        $plan = $this->plan([], ['Desayuno' => ['CER_SG' => 1]]);
        $menu = ['tiempos' => [['tiempo' => 'Desayuno', 'platillo' => 'Tortillas', 'alimentos' => [
            ['id' => $this->food('Tortilla de maíz')->id, 'equivalentes' => 0.3],
            ['id' => $this->food('Pan tostado')->id, 'equivalentes' => 0.7],
        ]]]];

        $result = MenuValidator::forPlan($plan)->validate($menu);

        $this->assertFalse($result->valid);
        $this->assertStringContainsString('múltiplos de 0.5', implode(' ', $result->errors));
    }

    public function test_validator_detects_missing_duplicated_and_extra_meals_and_bad_structure(): void
    {
        $plan = $this->plan();
        $validator = MenuValidator::forPlan($plan);
        $menu = $this->validMenu($plan);

        $missing = $menu;
        array_pop($missing['tiempos']);
        $this->assertContains('Falta el tiempo «Cena».', $validator->validate($missing)->errors);

        $duplicated = $menu;
        $duplicated['tiempos'][] = $menu['tiempos'][0];
        $this->assertStringContainsString('más de una vez', implode(' ', $validator->validate($duplicated)->errors));

        $extra = $menu;
        $extra['tiempos'][] = ['tiempo' => 'Merienda', 'platillo' => 'Fruta', 'alimentos' => []];
        $this->assertStringContainsString('«Merienda» no está en el plan', implode(' ', $validator->validate($extra)->errors));

        $this->assertFalse($validator->validate(['menu' => []])->valid);
        $this->assertFalse($validator->validate('no es json')->valid);
    }

    public function test_validator_warns_about_repetitions_and_few_regional_foods(): void
    {
        $grid = ['Desayuno' => ['CER_SG' => 1], 'Comida' => ['CER_SG' => 1], 'Cena' => ['CER_SG' => 1]];
        $plan = $this->plan(['region_preference' => 'yucateco'], $grid);
        $tortilla = $this->food('Tortilla de maíz')->id;
        $menu = ['tiempos' => array_map(fn ($time) => ['tiempo' => $time, 'platillo' => 'Tortillas', 'alimentos' => [['id' => $tortilla, 'equivalentes' => 1]]], array_keys($grid))];

        $result = MenuValidator::forPlan($plan)->validate($menu);

        $this->assertTrue($result->valid);
        $this->assertStringContainsString('aparece en 3 tiempos', implode(' ', $result->warnings));
        $this->assertStringContainsString('comida yucateca', implode(' ', $result->warnings));
    }

    // ───────── Prompt ─────────

    public function test_prompt_does_not_leak_personal_data_or_excluded_foods(): void
    {
        $plan = $this->plan(['region_preference' => 'yucateco']);
        $pavo = $this->food('Pavo');
        $plan->patient->excludedFoods()->attach($pavo->id, ['reason' => 'dislike']);

        $prompt = MenuPrompt::build($plan, MenuValidator::forPlan($plan));
        $all = $prompt->system."\n".$prompt->message;

        $this->assertStringNotContainsString('Rosa', $all);
        $this->assertStringNotContainsString('Canché', $all);
        $this->assertStringNotContainsString('rosa.canche@example.com', $all);
        $this->assertStringNotContainsString('9991234567', $all);
        $this->assertStringNotContainsString('Hipotiroidismo', $all);
        // El excluido no está en la lista de alimentos permitidos.
        $this->assertStringNotContainsString("{$pavo->id} | Pavo", $all);

        $this->assertStringContainsString('Sexo: Femenino. Edad: 34 años.', $prompt->message);
        $this->assertMatchesRegularExpression('/^Desayuno: .*Cereales sin grasa \[CER_SG\]: 2, .*Carne y sustitutos.*\[AOA\]: 1$/m', $prompt->message);
        $this->assertStringContainsString('Cereales (con o sin grasa) [CER]: 1.5', $prompt->message);
        $this->assertStringContainsString('comida yucateca', $prompt->message);
        $tortilla = $this->food('Tortilla de maíz');
        $this->assertStringContainsString("{$tortilla->id} | Tortilla de maíz", $prompt->message);
        $this->assertStringContainsString('[LIB]', $prompt->message);
    }

    // ───────── Proveedor Anthropic (Http::fake) ─────────

    public function test_anthropic_valid_tool_use_saves_the_menu(): void
    {
        $plan = $this->plan();
        $this->useAnthropic();
        Http::fake(['api.anthropic.com/*' => Http::response($this->anthropicResponse($this->validMenu($plan)))]);

        $result = app(AiMenuGenerator::class)->generate($plan);

        $this->assertTrue($result->valid);
        $this->assertInstanceOf(Menu::class, $result->menu);
        $this->assertSame('ai', $result->menu->origin);
        $this->assertSame('draft', $result->menu->status);
        $this->assertSame(['Desayuno', 'Comida', 'Cena'], $result->menu->meals()->pluck('meal_time')->all());
        $this->assertGreaterThan(0, $result->menu->meals->flatMap->items->count());

        $generation = AiGeneration::sole();
        $this->assertSame('anthropic', $generation->provider);
        $this->assertSame('claude-sonnet-5-5', $generation->model);
        $this->assertSame(1, $generation->attempts);
        $this->assertTrue($generation->valid_first_try);
        $this->assertTrue($generation->valid_final);
        $this->assertSame(3000, $generation->input_tokens);
        $this->assertSame(600, $generation->output_tokens);
        $this->assertSame($this->user->id, $generation->nutritionist_id);
        $this->assertTrue($generation->generatable->is($result->menu));

        Http::assertSent(fn (Request $r) => $r->url() === 'https://api.anthropic.com/v1/messages'
            && $r->hasHeader('x-api-key', 'llave-de-prueba')
            && $r->hasHeader('anthropic-version', '2023-06-01')
            && $r['tool_choice'] === ['type' => 'auto']
            && $r['tools'][0]['name'] === 'entregar_menu'
            && $r['model'] === 'claude-sonnet-5-5');
    }

    public function test_anthropic_invalid_then_corrected_menu_retries_with_the_errors(): void
    {
        $plan = $this->plan();
        $this->useAnthropic();
        $good = $this->validMenu($plan);
        $bad = $good;
        $bad['tiempos'][0]['alimentos'][$this->itemIndex($bad, 0, ['CER_SG'])]['equivalentes'] += 0.5;
        Http::fake(['api.anthropic.com/*' => Http::sequence()
            ->push($this->anthropicResponse($bad))
            ->push($this->anthropicResponse($good))]);

        $result = app(AiMenuGenerator::class)->generate($plan);

        $this->assertTrue($result->valid);
        $generation = AiGeneration::sole();
        $this->assertSame(2, $generation->attempts);
        $this->assertFalse($generation->valid_first_try);
        $this->assertTrue($generation->valid_final);
        $this->assertSame(6000, $generation->input_tokens);
        $this->assertStringContainsString('suma 2.5 equivalentes', json_encode($generation->errors, JSON_UNESCAPED_UNICODE));

        $requests = Http::recorded();
        $this->assertCount(2, $requests);
        $retry = $requests[1][0]['messages'];
        $this->assertCount(3, $retry, 'mantiene el historial: usuario, asistente, tool_result');
        $this->assertSame('assistant', $retry[1]['role']);
        $last = $retry[2]['content'][0];
        $this->assertSame('tool_result', $last['type']);
        $this->assertTrue($last['is_error']);
        $this->assertStringContainsString('suma 2.5 equivalentes', $last['content']);
    }

    public function test_anthropic_text_only_answer_with_json_is_read(): void
    {
        $plan = $this->plan();
        $this->useAnthropic();
        $text = "Aquí está el menú:\n```json\n".json_encode($this->validMenu($plan), JSON_UNESCAPED_UNICODE)."\n```";
        Http::fake(['api.anthropic.com/*' => Http::response($this->anthropicResponse(null, $text))]);

        $result = app(AiMenuGenerator::class)->generate($plan);

        $this->assertTrue($result->valid);
        $this->assertNotNull($result->menu);
    }

    public function test_anthropic_retry_without_tool_use_is_sent_as_text(): void
    {
        $plan = $this->plan();
        $this->useAnthropic();
        Http::fake(['api.anthropic.com/*' => Http::sequence()
            ->push($this->anthropicResponse(null, 'No puedo.'))
            ->push($this->anthropicResponse($this->validMenu($plan)))]);

        $result = app(AiMenuGenerator::class)->generate($plan);

        $this->assertTrue($result->valid);
        $retry = Http::recorded()[1][0]['messages'];
        $this->assertIsString($retry[2]['content']);
        $this->assertStringContainsString('El menú no es válido', $retry[2]['content']);
    }

    public function test_anthropic_http_error_throws_a_spanish_message_and_records_the_attempt(): void
    {
        $plan = $this->plan();
        $this->useAnthropic();
        Http::fake(['api.anthropic.com/*' => Http::response(['type' => 'error'], 500)]);

        try {
            app(AiMenuGenerator::class)->generate($plan);
            $this->fail('Debió lanzar AiMenuException');
        } catch (AiMenuException $e) {
            $this->assertStringContainsString('El servicio de IA no está disponible', $e->getMessage());
        }

        $generation = AiGeneration::sole();
        $this->assertFalse($generation->valid_final);
        $this->assertTrue($generation->generatable->is($plan));
        $this->assertSame(0, Menu::count());
    }

    public function test_missing_api_key_is_reported_in_spanish(): void
    {
        $plan = $this->plan();
        config(['nutriia.ai_provider' => 'anthropic', 'nutriia.anthropic_key' => null]);
        Http::fake();

        $this->expectException(AiMenuException::class);
        $this->expectExceptionMessage('ANTHROPIC_API_KEY');

        try {
            app(AiMenuGenerator::class)->generate($plan);
        } finally {
            $this->assertSame(1, AiGeneration::count());
            Http::assertNothingSent();
        }
    }

    public function test_a_menu_still_invalid_after_the_retry_is_not_saved(): void
    {
        $plan = $this->plan();
        $this->useAnthropic();
        $bad = $this->validMenu($plan);
        $bad['tiempos'][0]['alimentos'][0]['id'] = 99999;
        Http::fake(['api.anthropic.com/*' => Http::response($this->anthropicResponse($bad))]);

        $result = app(AiMenuGenerator::class)->generate($plan);

        $this->assertFalse($result->valid);
        $this->assertNull($result->menu);
        $this->assertNotEmpty($result->errors);
        $this->assertSame(0, Menu::count());
        $generation = AiGeneration::sole();
        $this->assertSame(2, $generation->attempts);
        $this->assertFalse($generation->valid_final);
        $this->assertTrue($generation->generatable->is($plan));
    }

    // ───────── Proveedor simulado y reemplazo de borradores ─────────

    public function test_simulated_provider_builds_a_valid_menu_and_can_fail_the_first_try(): void
    {
        $plan = $this->plan(['region_preference' => 'yucateco']);
        config(['nutriia.simulated_fail_first' => true]);

        $result = app(AiMenuGenerator::class)->generate($plan);

        $this->assertTrue($result->valid, implode("\n", $result->errors));
        $generation = AiGeneration::sole();
        $this->assertSame('simulated', $generation->provider);
        $this->assertSame(2, $generation->attempts);
        $this->assertFalse($generation->valid_first_try);
        $this->assertTrue($generation->valid_final);
    }

    public function test_simulated_menu_respects_vegetarian_and_exclusions(): void
    {
        $plan = $this->plan(['is_vegetarian' => true], ['Comida' => ['AOA' => 1, 'LEG' => 1, 'CER_SG' => 2]]);
        $plan->patient->excludedFoods()->attach($this->food('Tortilla de maíz')->id, ['reason' => 'dislike']);

        $menu = $this->validMenu($plan);
        $result = MenuValidator::forPlan($plan)->validate($menu);

        $this->assertTrue($result->valid, implode("\n", $result->errors));
    }

    public function test_replaces_the_previous_ai_draft_but_not_approved_or_dish_menus(): void
    {
        $plan = $this->plan();
        $approved = $plan->menus()->create(['origin' => 'ai', 'status' => 'approved', 'approved_at' => now()]);
        $dishes = $plan->menus()->create(['origin' => 'auto', 'status' => 'draft']);

        $first = app(AiMenuGenerator::class)->generate($plan)->menu;
        $second = app(AiMenuGenerator::class)->generate($plan)->menu;

        $this->assertNull(Menu::find($first->id), 'el borrador IA anterior se reemplaza');
        $this->assertNotNull(Menu::find($second->id));
        $this->assertNotNull(Menu::find($approved->id));
        $this->assertNotNull(Menu::find($dishes->id));
        $this->assertSame(3, $plan->menus()->count());
        $this->assertSame(2, AiGeneration::count(), 'cada uso queda registrado');
    }
}
