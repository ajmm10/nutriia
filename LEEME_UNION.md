# NutriIA — Unión con tus cambios (28 nov 2026)

Este zip trae **solo 9 archivos**. Se copian encima de tu proyecto sin tocar nada más.
Probado sobre tu propio proyecto: **114 pruebas en verde** (incluidas las tuyas del sugeridor y del menú).

## Instalación
```bash
git add . && git commit -q -m "Antes de la unión"      # respaldo
unzip -o ~/Downloads/nutriia_union.zip -d .
npm run build
php artisan test
git add . && git commit -q -m "Unión: sugeridor, platillos, impresión y correcciones"
```

## Qué se recuperó (lo había borrado el zip de la revisión)
| Archivo | Qué hace |
| --- | --- |
| `resources/views/pages/plans/form.blade.php` | Botón **Sugerir equivalentes** y botón **Crear plan con platillos** (`save(true)`); si la tabla está vacía, primero sugiere |
| `resources/views/pages/plans/show.blade.php` | Sección **Menú de platillos** con **Generar otro menú** (`buildMenu`) |
| `app/Models/Food.php` | `portionFor()`: porción para N equivalentes ("1/2 taza" × 3 = "1 1/2 taza"; gramos redondeados) |

## Qué se agregó o corrigió
| Archivo | Cambio |
| --- | --- |
| `app/Models/Measurement.php` | IMC correcto con PHP 8.4+ (antes salía 31.2 en lugar de 31.3) |
| `app/Http/Controllers/PlanPrintController.php`, `resources/views/plans/print.blade.php` | La hoja impresa incluye el **Menú sugerido** si el plan tiene uno |
| `resources/js/plan-progress.js` | Alerta de progreso para "Crear plan con platillos" |
| `tests/Feature/NutriIA/PlanPrintTest.php` | Prueba del menú en la hoja impresa |
| `tests/Feature/Settings/SecurityTest.php` | Regresa a la versión de **tu** kit (en español) |
