# Arquitectura de NutriIA

## Stack

| Capa | Tecnología |
| --- | --- |
| Servidor | PHP 8.4, Laravel 13 |
| Interfaz | Livewire 4 (componentes de un solo archivo), Flux, Tailwind 4 |
| Acceso | Laravel Fortify (login, dos pasos, llaves de acceso) |
| Base de datos | SQLite en local y pruebas; MySQL en producción |
| IA | API de mensajes de Anthropic con el cliente HTTP de Laravel (sin SDK), o un proveedor simulado |
| Pruebas | PHPUnit |
| Assets | Vite+ (`npm run build`), Node 22 o superior |

## Estructura de carpetas

```
app/
  Console/Commands/     nutriia:metricas, nutriia:crear-nutriologo
  Http/Controllers/     PlanPrintController (hoja imprimible)
  Http/Middleware/      SecurityHeaders
  Models/               Modelos; Concerns/ y Scopes/ (aislamiento)
  Policies/             Patient, Consultation, NutritionPlan
  Nutrition/            Cálculo: EnergyCalculator, PlanTotals, EquivalentSuggester,
                        MenuBuilder, DishCatalog, PilotMetrics
  Nutrition/Ai/         AiMenuGenerator, MenuPrompt, MenuValidator, Providers/
config/nutriia.php      Proveedor, modelo, reintentos, proxies
database/               Migraciones, seeders y data/smae_alimentos.csv
resources/views/pages/  Pantallas Livewire
resources/views/plans/  Hoja impresa
tests/Feature/NutriIA/  Pruebas del producto
```

## Modelo de datos

```mermaid
erDiagram
    users ||--o{ patients : atiende
    users ||--o{ ai_generations : genera
    patients ||--o{ consultations : tiene
    consultations ||--o| measurements : registra
    patients ||--o{ nutrition_plans : tiene
    patients }o--o{ foods : excluye
    nutrition_plans ||--o{ plan_equivalents : reparte
    nutrition_plans ||--o{ menus : tiene
    menus ||--o{ menu_meals : contiene
    menu_meals ||--o{ menu_items : lista
    foods ||--o{ menu_items : usa
    smae_subgroups ||--o{ foods : clasifica
    smae_subgroups ||--o{ plan_equivalents : cuenta
```

| Tabla | Contenido principal |
| --- | --- |
| `users` | Nutriólogos; cédula en `professional_license` |
| `patients` | Datos y antecedentes; `nutritionist_id`; borrado lógico |
| `patient_excluded_foods` | Alimento excluido y motivo |
| `consultations`, `measurements` | Visitas y mediciones |
| `nutrition_plans`, `plan_equivalents` | Fórmula, GEB, GET, meta, macros y equivalentes por tiempo |
| `smae_subgroups`, `foods` | Catálogo SMAE (164 alimentos) |
| `menus`, `menu_meals`, `menu_items` | `origin` (`ai` o `auto`), `status` (`draft` o `approved`), `edited_after_ai`, `approved_at` |
| `ai_generations` | Proveedor, modelo, intentos, validez, errores, tokens, latencia. Ligada al menú, o al plan si falló |

Las columnas `consultations.ai_summary` y `summary_status` existen pero ninguna pantalla las usa todavía.

Más detalle en [modelo_de_datos.md](../modelo_de_datos.md) (documento de diseño inicial).

## Menú con IA

```mermaid
flowchart TD
    A[Plan por equivalentes] --> B[MenuPrompt: plan y alimentos permitidos]
    B --> C[Proveedor: anthropic o simulated]
    C --> D{MenuValidator}
    D -- inválido, primer intento --> E[Reintento con la lista de errores]
    E --> C
    D -- inválido otra vez --> F[No se guarda menú]
    D -- válido --> G[Borrador origin=ai]
    G --> H[Revisión: cambiar alimentos y nombres]
    H --> I{MenuValidator}
    I -- con errores --> H
    I -- válido --> J[Aprobado]
    H --> K[Descartado]
    F --> L[(ai_generations)]
    G --> L
```

- Se registra una fila en `ai_generations` en cada uso, también cuando falla.
- El modelo entrega el menú con la herramienta `entregar_menu`; si responde en texto, se lee el JSON.
- El validador comprueba estructura, tiempos, ids existentes, exclusiones, vegetarianismo, múltiplos de 0.5 y sumas exactas por subgrupo. Los avisos (repeticiones, desviación de kcal mayor a 10 %, pocos alimentos regionales) no bloquean.
- La misma validación se repite sobre el menú guardado en la pantalla de revisión.

## Aislamiento entre nutriólogos

1. **Global scope** `OwnedByNutritionistScope` en `Patient` y `AiGeneration` (trait `BelongsToNutritionist`): con sesión, toda consulta se filtra por `nutritionist_id`. El paciente ajeno da 404.
2. **Rutas anidadas con `scopeBindings`:** consulta, plan y menú deben pertenecer al paciente de la URL.
3. **Policies** (`PatientPolicy`, `ConsultationPolicy`, `NutritionPlanPolicy`): segunda barrera que no depende del scope. Los menús se autorizan a través de su plan.

Sin sesión (consola, seeders) el scope no filtra. Por eso `PilotMetrics` recibe el id del nutriólogo y filtra explícitamente.

## Privacidad

**Se envía a la IA:** sexo, edad, objetivo, si es vegetariano, preferencia regional, nombres de los alimentos excluidos, equivalentes por tiempo de comida y el catálogo permitido. En un reintento, además, los errores del validador y la respuesta anterior.

**No se envía:** nombre, teléfono, correo, ocupación, antecedentes, notas, consultas ni mediciones.

**Riesgo conocido:** el objetivo es texto libre; lo que el nutriólogo escriba ahí sí se envía.

Además:

- La llave de la API solo está en las variables del servidor.
- Los errores de base de datos se registran sin los valores de la consulta; los errores inesperados de la IA, solo con tipo y lugar.
- Las métricas exportadas no llevan datos de pacientes.
- Registro público apagado en producción, límite de 5 intentos de login por minuto y encabezados `X-Frame-Options`, `X-Content-Type-Options` y `Referrer-Policy`.

## Decisiones de diseño

| Decisión | Razón |
| --- | --- |
| La IA no calcula | Los cálculos clínicos deben ser reproducibles y verificables; un modelo de lenguaje puede equivocarse |
| Lista cerrada de alimentos por id | Impide alimentos inventados y permite validar |
| Los alimentos excluidos no se ofrecen a la IA y además se validan | Dos barreras contra alergias |
| Todo menú nace como borrador | La decisión es del nutriólogo |
| Un solo reintento | Limita costo y espera |
| Proveedor simulado | Desarrollar y probar sin internet ni costo |
| Menú de platillos sin IA | Alternativa cuando la IA falla y punto de comparación para la tesis |
| Medir desde el primer uso | `ai_generations` y `edited_after_ai` son los resultados del piloto |
| Guardar peso, talla y edad en el plan | El cálculo se puede reproducir aunque cambien las mediciones |

## Limitaciones conocidas

- Sin ecuaciones pediátricas (menores de 18: GEB manual).
- Un plan guardado no se edita.
- En la revisión solo se cambian alimentos equivalentes y nombres de platillo.
- Sin servicio de correo configurado, no hay recuperación de contraseña.
- Eliminar la cuenta de un nutriólogo borra sus pacientes y registros de IA.
- Regenerar o descartar un borrador de IA lo borra; su generación queda contada como no aprobada.
