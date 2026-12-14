# NutriIA

Plataforma web para que nutriólogos lleven el expediente de sus pacientes, calculen planes de alimentación y armen menús con apoyo de inteligencia artificial.

**Regla principal: la IA sugiere, el nutriólogo decide. La IA no calcula.** Las calorías, los macronutrimentos y los equivalentes los calcula el código; la IA solo propone qué alimentos usar y nada se da por bueno sin la aprobación del nutriólogo.

## Funciones

- **Expediente:** datos, antecedentes, alergias y alimentos excluidos. Cada nutriólogo solo ve a sus pacientes.
- **Consultas y mediciones:** peso, talla, cintura, cadera, % de grasa, IMC y evolución del peso.
- **Plan por equivalentes del SMAE:** gasto energético, macros, reparto por tiempo de comida y sugerencia de equivalentes.
- **Menú de platillos:** armado con reglas fijas y platillos yucatecos, sin IA.
- **Menú con IA y validador:** la propuesta se comprueba contra el plan y las exclusiones antes de guardarse.
- **Revisión y aprobación:** cambiar alimentos equivalentes, renombrar platillos, aprobar o descartar.
- **Impresión:** hoja del plan con menú y lista de intercambio, lista para guardar como PDF.
- **Métricas del piloto:** validez, latencia, aprobaciones y exportación a CSV.

## Stack

Laravel 13 · Livewire 4 · Flux · Tailwind · PHPUnit · SQLite o MySQL.

Requiere **PHP 8.4+** y **Node 22+**, además de Composer.

## Instalación local

1. Descarga el código y entra a la carpeta:

   ```bash
   git clone <url-del-repositorio> nutriia
   cd nutriia
   ```

2. Instala las dependencias:

   ```bash
   composer install
   npm install
   ```

3. Crea la configuración y la clave de la aplicación:

   ```bash
   cp .env.example .env
   php artisan key:generate
   ```

4. Crea la base de datos con el catálogo SMAE y los datos demo:

   ```bash
   touch database/database.sqlite
   php artisan migrate --seed
   ```

5. Compila los assets y arranca:

   ```bash
   npm run build
   composer run dev
   ```

6. Abre <http://localhost:8000>.

Por defecto se usa la **IA simulada** (sin internet ni costo). Para usar la real, pon en `.env` `NUTRIIA_AI_PROVIDER=anthropic` y tu llave en `ANTHROPIC_API_KEY`. El archivo `.env` nunca se sube a Git.

## Usuarios demo

Solo se crean en local (`APP_ENV=local`).

| Correo | Contraseña |
| --- | --- |
| `demo@nutriia.test` | `password` |
| `demo2@nutriia.test` | `password` |

## Pruebas

```bash
php artisan test
```

Actualmente son **169 pruebas** (998 aserciones). Nunca llaman a la API real.

## Comandos propios

```bash
php artisan nutriia:crear-nutriologo [--lista=archivo.csv]
php artisan nutriia:metricas [--desde=AAAA-MM-DD] [--hasta=AAAA-MM-DD] [--csv]
```

## Documentación

- [Cómo publicar en internet](DEPLOY.md)
- [Manual de usuario](docs/entrega/MANUAL_DE_USUARIO.md)
- [Arquitectura](docs/entrega/ARQUITECTURA.md)
- [Pruebas](docs/entrega/PRUEBAS.md)
- [Resultados del piloto (plantilla)](docs/entrega/RESULTADOS_PILOTO.md)
- [Modelo de datos](docs/modelo_de_datos.md)

## Autor

Ángel de Jesús May Magaña  
Ingeniería en Desarrollo de Software y Negocios Digitales · Tecnológico de Software · 2026
