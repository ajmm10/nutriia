<?php

namespace Tests\Feature\NutriIA;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Fase 4: alta de nutriólogos del piloto por consola. */
class CreateNutritionistTest extends TestCase
{
    use RefreshDatabase;

    private ?string $csv = null;

    protected function tearDown(): void
    {
        if ($this->csv) {
            @unlink($this->csv);
        }
        parent::tearDown();
    }

    private function csv(string $content): string
    {
        $this->csv = tempnam(sys_get_temp_dir(), 'nutri');
        file_put_contents($this->csv, $content);

        return $this->csv;
    }

    public function test_pide_los_datos_y_crea_la_cuenta_verificada(): void
    {
        $this->artisan('nutriia:crear-nutriologo')
            ->expectsQuestion('Nombre completo', 'Laura Chan')
            ->expectsQuestion('Correo', 'Laura@Ejemplo.MX')
            ->expectsQuestion('Cédula profesional (opcional, Enter para omitir)', '7654321')
            ->expectsOutputToContain('1 cuenta(s) creada(s)')
            ->assertSuccessful();

        $user = User::where('email', 'laura@ejemplo.mx')->firstOrFail();
        $this->assertSame('Laura Chan', $user->name);
        $this->assertSame('7654321', $user->professional_license);
        $this->assertTrue($user->hasVerifiedEmail());
    }

    public function test_la_contrasena_mostrada_sirve_para_entrar(): void
    {
        $path = $this->csv("nombre,correo,cedula\nAna Poot,ana@ejemplo.mx,\n");

        $this->assertSame(0, Artisan::call('nutriia:crear-nutriologo', ['--lista' => $path]));
        preg_match('/ana@ejemplo\.mx\s*\|\s*([A-Za-z0-9]{16})\s*\|/', Artisan::output(), $m);

        $this->assertNotEmpty($m, 'No se mostró la contraseña temporal.');
        $user = User::where('email', 'ana@ejemplo.mx')->firstOrFail();
        $this->assertTrue(Hash::check($m[1], $user->password));
        $this->assertNull($user->professional_license);

        $this->post(route('login.store'), ['email' => 'ana@ejemplo.mx', 'password' => $m[1]]);
        $this->assertAuthenticatedAs($user);
    }

    public function test_da_de_alta_a_varios_y_reporta_las_filas_con_error(): void
    {
        User::factory()->create(['email' => 'repetido@ejemplo.mx']);
        // Como lo guarda Excel en español: BOM y punto y coma.
        $path = $this->csv("\xEF\xBB\xBFnombre;correo;cedula\nUno Dos;uno@ejemplo.mx;111\nTres;repetido@ejemplo.mx;222\n;sin-arroba;\n\nCuatro;cuatro@ejemplo.mx;\n");

        $this->artisan('nutriia:crear-nutriologo', ['--lista' => $path])
            ->expectsOutputToContain('2 cuenta(s) creada(s)')
            ->expectsOutputToContain('Línea 3')
            ->expectsOutputToContain('Línea 4')
            ->assertFailed();

        $this->assertSame(3, User::count());
        $this->assertNotNull(User::where('email', 'cuatro@ejemplo.mx')->first());
    }

    public function test_rechaza_un_archivo_inexistente_o_sin_encabezados(): void
    {
        $this->artisan('nutriia:crear-nutriologo', ['--lista' => '/no/existe.csv'])
            ->expectsOutputToContain('No se pudo abrir')
            ->assertFailed();

        $this->artisan('nutriia:crear-nutriologo', ['--lista' => $this->csv("Ana,ana@ejemplo.mx\n")])
            ->expectsOutputToContain('columnas')
            ->assertFailed();

        $this->assertSame(0, User::count());
    }
}
