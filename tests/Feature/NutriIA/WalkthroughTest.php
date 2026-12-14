<?php

namespace Tests\Feature\NutriIA;

use App\Models\Consultation;
use App\Models\Measurement;
use App\Models\NutritionPlan;
use App\Models\Patient;
use App\Models\User;
use App\Nutrition\MenuBuilder;
use Database\Seeders\FoodSeeder;
use Database\Seeders\SmaeSubgroupSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Fase 5: recorrido de punta a punta (pantallas, enlaces internos, idioma y estados vacíos). */
class WalkthroughTest extends TestCase
{
    use RefreshDatabase;

    private const ENGLISH = '/\b(Settings|Profile|Password|Security|Appearance|Log ?in|Log ?out|Sign (in|up)|Email|Save|Cancel|Delete|Dashboard|Register|Search|Previous|Next|Not Found|Forbidden)\b/';

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.locale' => 'es']);
        app()->setLocale('es');
        $this->seed([SmaeSubgroupSeeder::class, FoodSeeder::class]);
    }

    public function test_todas_las_pantallas_y_sus_enlaces_abren_en_espanol(): void
    {
        $user = User::factory()->create(['name' => 'Ana Poot']);
        $this->actingAs($user);
        $patient = Patient::factory()->for($user, 'nutritionist')->create(['name' => 'Rosa Chan']);
        $consultation = Consultation::factory()->for($patient)->create();
        Measurement::factory()->for($consultation)->create();
        $plan = NutritionPlan::create([
            'patient_id' => $patient->id, 'activity_factor' => 1.375, 'bmr_kcal' => 1400, 'tdee_kcal' => 1900,
            'target_kcal' => 1600, 'protein_pct' => 20, 'fat_pct' => 30, 'carbs_pct' => 50, 'age_years' => 30, 'status' => 'active',
        ]);
        $plan->equivalents()->create(['meal_time' => 'Desayuno', 'smae_subgroup_code' => 'FRU', 'equivalents' => 1, 'meal_order' => 0]);
        $menu = MenuBuilder::createFor($plan);

        $this->crawl([
            route('dashboard'), route('patients.index'), route('patients.create'), route('professional.edit'),
            route('metrics.index'), route('profile.edit'), route('appearance.edit'), route('security.edit'),
            route('patients.show', $patient), route('patients.edit', $patient), route('consultations.create', $patient),
            route('consultations.edit', [$patient, $consultation]), route('plans.create', $patient),
            route('plans.show', [$patient, $plan]), route('plans.print', [$patient, $plan]),
            route('menus.review', [$patient, $plan, $menu]),
        ]);
    }

    public function test_las_pantallas_de_acceso_estan_en_espanol(): void
    {
        $this->crawl([route('login'), route('password.request'), route('register')]);
    }

    public function test_una_cuenta_nueva_ve_estados_vacios(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $this->get(route('dashboard'))->assertSee('Todavía no hay consultas');
        $this->get(route('patients.index'))->assertSee('Aún no tienes pacientes');
        $this->get(route('metrics.index'))->assertSee('Aún no hay menús con IA');

        $patient = Patient::factory()->for($user, 'nutritionist')->create();
        $this->get(route('patients.show', $patient))
            ->assertSee('Sin consultas todavía')->assertSee('Sin plan vigente')->assertSee('Ninguno.');

        Livewire::test('pages::patients.show', ['patient' => $patient])
            ->set('foodSearch', 'zzzz')
            ->assertSee('Ningún alimento coincide');
    }

    /** Abre cada dirección y, después, cada enlace interno que aparezca en ellas. */
    private function crawl(array $urls): void
    {
        $queue = $urls;
        $seen = [];

        while ($url = array_shift($queue)) {
            $url = str_replace('&amp;', '&', strtok($url, '#'));
            if (isset($seen[$url])) {
                continue;
            }
            $seen[$url] = true;

            $response = $this->get($url);
            // Seguridad pide confirmar la contraseña: es una redirección válida.
            $this->assertContains($response->status(), [200, 302], "Enlace roto: {$url}");
            if ($response->status() === 302) {
                $queue[] = $response->headers->get('Location');

                continue;
            }

            $html = (string) $response->getContent();
            $visible = strip_tags(preg_replace('#<(script|style|svg)\b.*?</\1>#s', ' ', $html));
            $this->assertDoesNotMatchRegularExpression(self::ENGLISH, $visible, "Texto en inglés en {$url}");

            preg_match_all('#<a\s[^>]*href="('.preg_quote(url('/'), '#').'[^"]*)"#', $html, $links);
            array_push($queue, ...$links[1]);
        }
    }
}
