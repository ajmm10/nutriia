<?php

namespace Tests\Feature\NutriIA;

use App\Models\AiGeneration;
use App\Models\Consultation;
use App\Models\NutritionPlan;
use App\Models\Patient;
use App\Models\User;
use App\Nutrition\PilotMetrics;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

/** Fase 3: métricas del piloto (servicio, página y comando). */
class PilotMetricsTest extends TestCase
{
    use RefreshDatabase;

    private function plan(User $owner, array $patientAttrs = []): NutritionPlan
    {
        $patient = Patient::factory()->for($owner, 'nutritionist')->create($patientAttrs);

        return NutritionPlan::create([
            'patient_id' => $patient->id, 'activity_factor' => 1.375, 'bmr_kcal' => 1400, 'tdee_kcal' => 1900,
            'target_kcal' => 1600, 'protein_pct' => 20, 'fat_pct' => 30, 'carbs_pct' => 50, 'age_years' => 30,
        ]);
    }

    /** Un uso de la IA ligado a un menú (o al plan si falló). */
    private function generation(User $owner, NutritionPlan $plan, array $gen = [], ?array $menu = null, ?CarbonInterface $at = null): AiGeneration
    {
        $target = $plan;
        if ($menu !== null) {
            $target = $plan->menus()->create($menu + ['origin' => 'ai']);
            $target->forceFill(['created_at' => $menu['created_at'] ?? now()])->save();
        }
        $g = new AiGeneration($gen + [
            'nutritionist_id' => $owner->id, 'provider' => 'simulated', 'model' => 'm', 'attempts' => 1,
            'valid_first_try' => true, 'valid_final' => true, 'input_tokens' => 1000, 'output_tokens' => 500, 'latency_ms' => 2000,
        ]);
        $g->generatable()->associate($target);
        $g->save();
        if ($at) {
            $g->forceFill(['created_at' => $at])->save();
        }

        return $g;
    }

    public function test_calcula_porcentajes_promedios_y_tiempo_a_aprobacion(): void
    {
        $user = User::factory()->create();
        $plan = $this->plan($user);
        $t0 = Carbon::parse('2026-12-01 10:00:00');

        // 1) válido a la primera, aprobado sin cambios a los 10 min.
        $this->generation($user, $plan, ['latency_ms' => 2000], ['status' => 'approved', 'edited_after_ai' => false, 'approved_at' => $t0->copy()->addMinutes(10), 'created_at' => $t0]);
        // 2) válido en el reintento, aprobado con cambios a los 30 min.
        $this->generation($user, $plan, ['attempts' => 2, 'valid_first_try' => false, 'latency_ms' => 6000, 'input_tokens' => 3000, 'output_tokens' => 1500], ['status' => 'approved', 'edited_after_ai' => true, 'approved_at' => $t0->copy()->addMinutes(30), 'created_at' => $t0]);
        // 3) válido, sigue en borrador.
        $this->generation($user, $plan, [], ['status' => 'draft', 'created_at' => $t0]);
        // 4) falló.
        $this->generation($user, $plan, ['attempts' => 2, 'valid_first_try' => false, 'valid_final' => false, 'input_tokens' => 0, 'output_tokens' => 0, 'latency_ms' => 0]);
        // Menú de platillos aprobado y otro en borrador.
        $plan->menus()->create(['origin' => 'auto', 'status' => 'approved', 'approved_at' => now()]);
        $plan->menus()->create(['origin' => 'auto', 'status' => 'draft']);

        $m = app(PilotMetrics::class)->summary($user->id);

        $this->assertSame(4, $m['generations_total']);
        $this->assertSame(1, $m['generations_failed']);
        $this->assertSame(50.0, $m['valid_first_try_pct']);   // 2 de 4
        $this->assertSame(75.0, $m['valid_final_pct']);       // 3 de 4
        $this->assertSame(1.5, $m['avg_attempts']);           // (1+2+1+2)/4
        $this->assertSame(2.5, $m['avg_latency_s']);          // (2+6+2+0)/4 s
        $this->assertSame(1250.0, $m['avg_input_tokens']);   // (1000+3000+1000+0)/4
        $this->assertSame(2, $m['ai_menus_approved']);
        $this->assertSame(50.0, $m['ai_approved_unchanged_pct']);
        $this->assertSame(50.0, $m['ai_approved_changed_pct']);
        $this->assertSame(20.0, $m['avg_minutes_to_approval']); // (10+30)/2
        $this->assertSame(['total' => 3, 'approved' => 2], $m['origin']['ai']);
        $this->assertSame(['total' => 2, 'approved' => 1], $m['origin']['auto']);
        $this->assertSame(1, $m['patients_created']);
        $this->assertSame(1, $m['plans_created']);
    }

    public function test_sin_datos_no_truena_y_devuelve_ceros_o_null(): void
    {
        $user = User::factory()->create();

        $m = app(PilotMetrics::class)->summary($user->id);

        $this->assertSame(0, $m['generations_total']);
        $this->assertSame(0, $m['ai_menus_approved']);
        foreach (['valid_first_try_pct', 'valid_final_pct', 'avg_attempts', 'avg_latency_s', 'avg_input_tokens', 'avg_output_tokens', 'ai_approved_unchanged_pct', 'ai_approved_changed_pct', 'avg_minutes_to_approval'] as $key) {
            $this->assertNull($m[$key], $key);
        }
        $this->assertSame(['total' => 0, 'approved' => 0], $m['origin']['auto']);
        $this->assertSame(0, app(PilotMetrics::class)->summary()['plans_created']);
    }

    public function test_el_filtro_de_fechas_funciona(): void
    {
        $user = User::factory()->create();
        $plan = $this->plan($user);
        $this->generation($user, $plan, [], null, Carbon::parse('2026-11-01 12:00:00'));
        $this->generation($user, $plan, [], null, Carbon::parse('2026-12-05 12:00:00'));
        $this->generation($user, $plan, [], null, Carbon::parse('2026-12-10 23:30:00'));

        $metrics = app(PilotMetrics::class);

        $this->assertSame(3, $metrics->summary($user->id)['generations_total']);
        $this->assertSame(2, $metrics->summary($user->id, Carbon::parse('2026-12-01'))['generations_total']);
        $this->assertSame(1, $metrics->summary($user->id, Carbon::parse('2026-12-01'), Carbon::parse('2026-12-07'))['generations_total']);
        // El día final se incluye completo.
        $this->assertSame(1, $metrics->summary($user->id, Carbon::parse('2026-12-10'), Carbon::parse('2026-12-10'))['generations_total']);
    }

    public function test_la_pagina_solo_muestra_datos_propios(): void
    {
        $mine = User::factory()->create();
        $other = User::factory()->create();
        $myPlan = $this->plan($mine, ['name' => 'Ana López']);
        $otherPlan = $this->plan($other, ['name' => 'Zoe Quiroz']);
        $this->generation($mine, $myPlan, [], ['status' => 'approved', 'approved_at' => now()]);
        foreach (range(1, 3) as $_) {
            $this->generation($other, $otherPlan);
        }

        $this->actingAs($mine);
        $component = Livewire::test('pages::metrics.index')->set('period', 'todo');

        $component->assertSeeHtml('data-test="metric-generated-value">1<')
            ->assertSee('AL')            // solo iniciales
            ->assertDontSee('Ana')
            ->assertDontSee('ZQ')
            ->assertDontSee('Zoe');

        $this->get(route('metrics.index'))->assertOk()->assertSee('Métricas');
    }

    public function test_la_pagina_requiere_sesion_y_muestra_estado_vacio(): void
    {
        $this->get(route('metrics.index'))->assertRedirect(route('login'));

        $this->actingAs(User::factory()->create());
        Livewire::test('pages::metrics.index')->assertSee('Aún no hay menús con IA')->assertSee('Sin generaciones');
    }

    public function test_el_filtro_de_periodo_de_la_pagina_cambia_los_datos(): void
    {
        $user = User::factory()->create();
        $plan = $this->plan($user);
        $this->generation($user, $plan, [], null, now()->subDays(20));
        $this->generation($user, $plan, [], null, now()->subDay());
        $this->actingAs($user);

        Livewire::test('pages::metrics.index')->set('period', '7')->assertSeeHtml('data-test="metric-generated-value">1<')
            ->set('period', '30')->assertSeeHtml('data-test="metric-generated-value">2<')
            ->set('period', 'todo')->assertSeeHtml('data-test="metric-generated-value">2<');
    }

    public function test_el_comando_genera_los_csv_sin_datos_de_pacientes(): void
    {
        $user = User::factory()->create(['email' => 'nutriologa@example.com']);
        $plan = $this->plan($user, ['name' => 'Paciente Secreto', 'email' => 'secreto@paciente.test']);
        Consultation::factory()->for(Patient::withoutGlobalScopes()->first())->create();
        $this->generation($user, $plan, [], ['status' => 'approved', 'edited_after_ai' => true, 'approved_at' => now()]);

        $dir = storage_path('app');
        @unlink($dir.'/metricas_piloto.csv');
        @unlink($dir.'/generaciones_piloto.csv');

        $this->artisan('nutriia:metricas', ['--csv' => true])
            ->expectsOutputToContain('Todos los nutriólogos')
            ->assertSuccessful();

        $metrics = file_get_contents($dir.'/metricas_piloto.csv');
        $rows = file_get_contents($dir.'/generaciones_piloto.csv');

        $this->assertStringContainsString('alcance,generations_total', $metrics);
        $this->assertStringContainsString('fecha,nutriologo_id,intentos', $rows);
        $this->assertCount(2, array_filter(explode("\n", $rows))); // encabezado + 1 generación
        foreach ([$metrics, $rows] as $csv) {
            foreach (['Paciente Secreto', 'secreto@paciente.test', 'nutriologa@example.com', $user->name] as $private) {
                $this->assertStringNotContainsString($private, $csv);
            }
        }
        $this->assertStringContainsString(",{$user->id},1,si,si,2000,1000,500,si,si", $rows);

        @unlink($dir.'/metricas_piloto.csv');
        @unlink($dir.'/generaciones_piloto.csv');
    }

    public function test_el_comando_rechaza_una_fecha_invalida(): void
    {
        $this->artisan('nutriia:metricas', ['--desde' => 'no-es-fecha'])
            ->expectsOutputToContain('Fecha no válida')
            ->assertFailed();
    }
}
