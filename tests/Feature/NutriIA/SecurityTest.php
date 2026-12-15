<?php

namespace Tests\Feature\NutriIA;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Laravel\Fortify\Features;
use PDOException;
use Tests\TestCase;

/** Fase 4: registro apagado, encabezados, límite de intentos, logs y seeders de producción. */
class SecurityTest extends TestCase
{
    use RefreshDatabase;

    private function env(string $key, ?string $value): void
    {
        if ($value === null) {
            putenv($key);
            unset($_ENV[$key], $_SERVER[$key]);

            return;
        }
        putenv("{$key}={$value}");
        $_ENV[$key] = $_SERVER[$key] = $value;
    }

    public function test_register_no_existe_con_el_registro_apagado(): void
    {
        $this->env('NUTRIIA_REGISTRO_PUBLICO', 'false');

        try {
            // Las rutas de Fortify se registran al arrancar: se levanta la app de nuevo.
            $this->refreshApplication();

            $this->assertFalse(Features::enabled(Features::registration()));
            $this->assertFalse(Route::has('register'));
            $this->get('/register')->assertNotFound();
            $this->post('/register', ['name' => 'X', 'email' => 'x@x.mx'])->assertNotFound();
            $this->get('/login')->assertOk()->assertDontSee('Regístrate')->assertDontSee('/register');
        } finally {
            $this->env('NUTRIIA_REGISTRO_PUBLICO', null);
        }
    }

    public function test_en_produccion_el_registro_esta_apagado_por_defecto(): void
    {
        $original = $_SERVER['APP_ENV'] ?? 'testing';
        $features = function (string $appEnv) {
            $this->env('APP_ENV', $appEnv);

            return (require config_path('fortify.php'))['features'];
        };

        try {
            $this->env('NUTRIIA_REGISTRO_PUBLICO', null);
            $this->assertNotContains(Features::registration(), $features('production'));
            $this->assertContains(Features::registration(), $features('local'));

            $this->env('NUTRIIA_REGISTRO_PUBLICO', 'true');
            $this->assertContains(Features::registration(), $features('production'));
        } finally {
            $this->env('NUTRIIA_REGISTRO_PUBLICO', null);
            $this->env('APP_ENV', $original);
        }
    }

    public function test_las_respuestas_llevan_los_encabezados_de_seguridad(): void
    {
        foreach (['/login', '/up', '/no-existe'] as $url) {
            $this->get($url)
                ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
                ->assertHeader('X-Content-Type-Options', 'nosniff')
                ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        }
    }

    public function test_el_login_limita_los_intentos(): void
    {
        $user = User::factory()->create();
        $attempt = fn () => $this->post(route('login.store'), ['email' => $user->email, 'password' => 'mala']);

        foreach (range(1, 5) as $_) {
            $attempt()->assertStatus(302);
        }
        $attempt()->assertTooManyRequests();
    }

    public function test_un_error_de_base_de_datos_no_escribe_datos_del_paciente_en_el_log(): void
    {
        $logged = [];
        Event::listen(function (MessageLogged $event) use (&$logged) {
            $logged[] = $event->message.' '.json_encode($event->context);
        });

        report(new QueryException('sqlite', 'insert into patients (name) values (?)', ['Paciente Secreto'], new PDOException("Duplicate entry 'Paciente Secreto'")));

        $this->assertCount(1, $logged);
        $this->assertStringContainsString('values (?)', $logged[0]);
        $this->assertStringNotContainsString('Paciente Secreto', $logged[0]);
    }

    public function test_db_seed_fuera_de_local_solo_carga_el_catalogo(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('patients', 0);
        $this->assertDatabaseCount('foods', 164);
    }
}
