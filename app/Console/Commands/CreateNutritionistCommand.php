<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Alta de los nutriólogos del piloto: el registro público está apagado en producción.
 * La contraseña temporal se muestra una sola vez y en la base solo queda cifrada (hash).
 */
class CreateNutritionistCommand extends Command
{
    protected $signature = 'nutriia:crear-nutriologo {--lista= : Archivo CSV con columnas nombre,correo,cedula}';

    protected $description = 'Crea cuentas de nutriólogo con el correo verificado y una contraseña temporal';

    public function handle(): int
    {
        $rows = $this->option('lista') !== null ? $this->readCsv((string) $this->option('lista')) : $this->askOne();
        if ($rows === null) {
            return self::FAILURE;
        }

        $created = [];
        $failed = [];
        foreach ($rows as $line => $row) {
            $data = [
                'name' => trim($row['nombre']),
                'email' => Str::lower(trim($row['correo'])),
                'professional_license' => trim($row['cedula']) ?: null,
            ];

            $validator = Validator::make($data, [
                'name' => ['required', 'string', 'max:255'],
                'email' => ['required', 'string', 'email', 'max:255', Rule::unique(User::class)],
                'professional_license' => ['nullable', 'string', 'max:20', 'regex:/^[0-9A-Za-z-]+$/'],
            ], [
                'professional_license.regex' => 'La cédula solo puede tener números, letras y guiones.',
            ], ['name' => 'nombre', 'email' => 'correo', 'professional_license' => 'cédula']);

            if ($validator->fails()) {
                $failed[] = ($this->option('lista') !== null ? "Línea {$line}: " : '').implode(' ', $validator->errors()->all());

                continue;
            }

            $password = Str::password(16, symbols: false);
            $user = new User($data + ['password' => $password]);
            $user->forceFill(['email_verified_at' => now()])->save();
            $created[] = [$user->name, $user->email, $password];
        }

        if ($created !== []) {
            $this->info(count($created).' cuenta(s) creada(s). Copia las contraseñas ahora: no se vuelven a mostrar.');
            $this->table(['Nombre', 'Correo', 'Contraseña temporal'], $created);
            $this->line('Pide a cada nutriólogo que la cambie en Configuración → Seguridad.');
        }
        foreach ($failed as $message) {
            $this->error($message);
        }

        return $failed === [] && $created !== [] ? self::SUCCESS : self::FAILURE;
    }

    /** @return array<int, array{nombre: string, correo: string, cedula: string}> */
    private function askOne(): array
    {
        return [1 => [
            'nombre' => (string) $this->ask('Nombre completo'),
            'correo' => (string) $this->ask('Correo'),
            'cedula' => (string) $this->ask('Cédula profesional (opcional, Enter para omitir)'),
        ]];
    }

    /** Acepta separador coma o punto y coma (Excel en español) y archivos con o sin BOM. */
    private function readCsv(string $path): ?array
    {
        if (! is_file($path) || ! is_readable($path)) {
            $this->error("No se pudo abrir el archivo: {$path}");

            return null;
        }

        $content = (string) file_get_contents($path);
        if (! mb_check_encoding($content, 'UTF-8')) {
            $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
        }
        $lines = preg_split('/\r\n|\r|\n/', preg_replace('/^\xEF\xBB\xBF/', '', $content));
        $delimiter = substr_count($lines[0], ';') > substr_count($lines[0], ',') ? ';' : ',';
        $parse = fn (string $line) => str_getcsv($line, $delimiter, escape: '');
        $header = array_map(fn ($h) => Str::ascii(Str::lower(trim((string) $h))), $parse(array_shift($lines)));

        if (! in_array('nombre', $header, true) || ! in_array('correo', $header, true)) {
            $this->error('El CSV debe tener en la primera línea las columnas: nombre,correo,cedula');

            return null;
        }

        $rows = [];
        foreach ($lines as $i => $line) {
            if (trim($line, " \t,;") === '') {
                continue;
            }
            $values = array_slice(array_pad($parse($line), count($header), ''), 0, count($header));
            $row = array_combine($header, array_map('strval', $values));
            $rows[$i + 2] = ['nombre' => $row['nombre'], 'correo' => $row['correo'], 'cedula' => $row['cedula'] ?? ''];
        }

        if ($rows === []) {
            $this->error('El CSV no tiene ningún nutriólogo.');

            return null;
        }

        return $rows;
    }
}
