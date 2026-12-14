# Pruebas de NutriIA

169 pruebas, 998 aserciones. Usan SQLite en memoria y el proveedor simulado o respuestas HTTP falsas: **nunca llaman a la API real**.

## Cómo correrlas

```bash
php artisan test                                              # todas
php artisan test tests/Feature/NutriIA/AiMenuTest.php         # un archivo
php artisan test --filter=vegetarian                          # por nombre
```

Contra MySQL (base vacía y exclusiva; las pruebas la borran), ver el comentario en `phpunit.xml`.

## Salida actual

```
  Tests:    169 passed (998 assertions)
  Duration: 9.44s
```

Las 169 pruebas también pasaron en MySQL 9.5. **No se han corrido en MySQL 8.**

## Por grupo

| Grupo | Archivo | Pruebas | Qué cubre |
| --- | --- | --- | --- |
| Fórmulas | `EnergyCalculatorTest` | 13 | GEB contra cálculo a mano, actividad y efecto térmico, menores, macros, adecuación |
| | `EquivalentSuggesterTest` | 8 | Cercanía a la meta, múltiplos de 0.5, vegetarianos, botón del plan |
| | `SmaeCatalogTest` | 3 | Valores de la tabla 2, carga del catálogo, seeders repetibles |
| Validador e IA | `AiMenuTest` | 20 | Cada regla del validador, privacidad del prompt, respuestas y errores de Anthropic, reintento, proveedor simulado |
| | `AiMenuReviewTest` | 14 | Proponer, revisar, cambiar, aprobar, descartar, impresión del aprobado, acceso ajeno |
| Aislamiento | `PatientIsolationTest` | 10 | Scope, rutas, policy, asignación del dueño, inicio |
| Expediente | `PatientRecordTest` | 11 | Validaciones, consultas, IMC, exclusiones, borrado lógico |
| | `ProfessionalProfileTest` | 2 | Cédula |
| Plan | `NutritionPlanTest` | 12 | Cálculo, guardado, reglas, archivar, copiar, plan ajeno |
| Menú de platillos | `MenuBuilderTest` | 13 | Suma exacta, yucatecos, exclusiones, vegetarianos, variantes |
| Impresión | `PlanPrintTest` | 7 | Contenido, lista de intercambio, menú, acceso |
| Métricas | `PilotMetricsTest` | 8 | Porcentajes, promedios, tiempo a aprobación, sin datos, fechas, datos propios, CSV sin datos personales |
| Seguridad | `SecurityTest` | 6 | Registro apagado, encabezados, límite de login, log sin datos, seeders de producción |
| | `CreateNutritionistTest` | 4 | Alta individual y por CSV, contraseña, errores |
| Recorrido | `WalkthroughTest` | 3 | Todas las pantallas y enlaces internos, títulos y textos comunes en inglés, estados vacíos |
| Del kit inicial | `Auth/*` | 19 | Login, verificación, contraseña, registro, dos pasos |
| | `Settings/*` | 11 | Perfil, eliminar cuenta, seguridad |
| | `DashboardTest`, `ExampleTest` (×2) | 5 | Inicio y raíz |

## Errores importantes encontrados y corregidos

Fuentes: `LEEME_REVISION.md`, `LEEME_UNION.md`, comentarios del código y la preparación para publicar (fases 3 a 5).

| Error | Efecto | Corrección |
| --- | --- | --- |
| IMC mal redondeado desde PHP 8.4 | 31.2 en lugar de 31.3 | Calcular como kg × 10 000 / cm² |
| Un paquete de cambios borró el sugeridor y el menú de platillos | Funciones perdidas | Se recuperaron |
| La raíz mostraba la bienvenida de Laravel | Pantalla en inglés | Redirige al login o al inicio |
| Login, configuración, errores y validaciones en inglés | Interfaz mezclada | Traducciones en `lang/` |
| El expediente se desbordaba en celular | Diseño roto | `min-w-0` en la columna |
| No había dónde capturar la cédula | No salía en el plan | Pantalla Perfil profesional |
| Nombre de índice de más de 64 caracteres | **Las migraciones fallaban en MySQL** | Nombre corto |
| `composer.json` pedía PHP 8.3 y las dependencias exigen 8.4 | La instalación podía fallar al publicar | `^8.4` |
| Paquetes PHP con vulnerabilidades conocidas | Riesgo de seguridad | Actualizados; `composer audit` sin avisos |
| Zona horaria en UTC | Horas 6 h adelantadas | `America/Merida` |
| Errores de base de datos con valores de la consulta en el log | Datos de pacientes en los registros | Se registran sin valores |
| Pestañas de Configuración en inglés | Interfaz mezclada | Títulos en español |
| Texto que prometía un resumen con IA inexistente | Confusión | Eliminado |
| La hoja impresa decía «plan aprobado» sin existir esa aprobación | Afirmación falsa | Se quitó «aprobado» |
| Buscar un alimento sin resultados no mostraba nada | Parecía no responder | Mensaje de estado vacío |

## Lo que las pruebas no cubren

- La API real de Anthropic.
- El navegador: alertas de progreso, llaves de acceso y diseño visual.
- El despliegue en Laravel Cloud o Railway.
