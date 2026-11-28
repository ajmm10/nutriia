# NutriIA — Sprint 2 (26 oct – 8 nov 2026)

Inicio de sesión, pacientes con aislamiento por nutriólogo, expediente, consultas y mediciones.
También trae el modelo de datos completo (14 tablas) y el catálogo SMAE cargado con seeders.

Probado con Laravel 13.39, Livewire 4.4, Flux 2 y PHP 8.3: **58 pruebas en verde**
(34 del starter kit + 24 de NutriIA).

## Instalación (en tu Mac)

1. Crea el proyecto con el starter kit de Livewire:

   ```bash
   laravel new nutriia
   ```
   Elige: **Livewire** · autenticación de Laravel · **SQLite** · pruebas con PHPUnit (o Pest; las dos corren estas pruebas).

2. Copia las carpetas de este zip encima del proyecto (`app`, `database`, `resources`, `routes`, `tests`, `docs`) y acepta reemplazar.
   Estos archivos del kit se reemplazan a propósito:
   - `routes/web.php` — rutas de pacientes y consultas
   - `resources/views/dashboard.blade.php` — pantalla de inicio
   - `resources/views/layouts/app/sidebar.blade.php` — menú lateral en español
   - `app/Models/User.php` — agrega `professional_license` y la relación `patients()`
   - `database/seeders/DatabaseSeeder.php`

3. En `.env`:

   ```
   APP_NAME=NutriIA
   APP_LOCALE=es
   APP_FAKER_LOCALE=es_MX
   ```

4. Base de datos, datos demo y servidor:

   ```bash
   php artisan migrate:fresh --seed
   composer run dev
   ```
   Entra a http://localhost:8000 con **demo@nutriia.test / password**.
   Un segundo nutriólogo (**demo2@nutriia.test / password**) tiene su propio paciente: sirve para mostrar el aislamiento.

5. Pruebas:

   ```bash
   php artisan test
   ```

## Qué incluye

| Área | Archivos |
| --- | --- |
| Modelo de datos (14 tablas) | `database/migrations/2026_10_26_*` |
| Catálogo SMAE | `SmaeSubgroupSeeder` (18 subgrupos + 4 grupos combinados), `FoodSeeder` + `database/data/smae_alimentos.csv` (164 alimentos, 21 yucatecos) |
| Aislamiento por nutriólogo | `app/Models/Scopes/OwnedByNutritionistScope.php`, `app/Models/Concerns/BelongsToNutritionist.php`, `app/Policies/*` |
| Pacientes | `resources/views/pages/patients/index` (lista y búsqueda), `form` (alta y edición) |
| Expediente | `resources/views/pages/patients/show` — indicadores, gráfica de peso, consultas, antecedentes, alimentos excluidos (alergias) |
| Consultas y mediciones | `resources/views/pages/consultations/form` — notas, peso, talla, cintura, cadera, % de grasa; IMC e índice cintura-cadera en vivo |
| Pruebas | `tests/Feature/NutriIA/` |
| Capturas | `docs/capturas/` |

## Decisiones para defender ante el asesor

- **Aislamiento en dos capas.** El global scope filtra cualquier consulta por el nutriólogo en sesión
  (el paciente de otro da 404 aunque se escriba la URL a mano) y las policies lo vuelven a revisar
  antes de ver, editar o borrar. Las consultas se resuelven *dentro* del paciente (`scopeBindings`).
- **Lo clínico lo calcula el código.** IMC, clasificación de la OMS e índice cintura-cadera viven en
  el modelo `Measurement` y tienen pruebas. La IA no participa en este sprint.
- **Alimentos excluidos desde ya.** Se guardan en `patient_excluded_foods`; en el sprint 4 se quitan
  de la lista que recibe la IA, igual que en la prueba de concepto.
- **Borrado lógico de pacientes** para no perder el historial clínico.
- **Grupos combinados** (carne y sustitutos, grasas, leche, cereales) cargados en `smae_subgroups`,
  porque así trabajan las nutriólogas del experimento del sprint 1.

## Siguiente: sprint 3 (9 – 22 nov)

Cálculo del gasto energético (Mifflin-St Jeor y factor de actividad), distribución de macros y
plan por equivalentes por tiempo de comida (`nutrition_plans` y `plan_equivalents` ya existen).
