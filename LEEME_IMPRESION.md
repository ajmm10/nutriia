# NutriIA — Impresión del plan y resumen del paciente

Botón **Imprimir plan** en la vista del plan, y **Imprimir plan y resumen** en el expediente (plan vigente).
Abre una hoja tamaño carta en otra pestaña con el botón **Imprimir o guardar PDF**
(en el diálogo de impresión se elige la impresora o "Guardar como PDF").

## Qué lleva la hoja
- Encabezado con nombre, cédula profesional y correo del nutriólogo, y la fecha del plan.
- Datos del paciente y alimentos que **no debe consumir** (alergias, intolerancias).
- Últimas 3 mediciones: peso, talla, IMC con clasificación, cintura y % de grasa.
- Meta diaria: kcal y gramos de proteínas, lípidos e hidratos.
- Equivalentes por tiempo de comida, con el color del grupo según el Plato del Bien Comer
  (y su nombre, para que se entienda en blanco y negro).
- **Lista de intercambio**: ejemplos de "1 equivalente es…" por grupo con las porciones del SMAE,
  sin los alimentos excluidos, solo vegetarianos si el paciente lo es y con los yucatecos primero si los prefiere.
- Indicaciones del plan, línea de firma y aviso de datos personales.

La cédula sale de `users.professional_license` (en los datos demo, Ana tiene 12345678).

## Instalación sobre el sprint 3
```bash
unzip -o ~/Downloads/nutriia_impresion.zip -d .
php artisan test
```
No hay migraciones nuevas.

## Archivos
| Archivo | Qué es |
| --- | --- |
| `app/Http/Controllers/PlanPrintController.php` | Arma la hoja y la lista de intercambio |
| `resources/views/plans/print.blade.php` | Hoja imprimible (estilos de impresión incluidos) |
| `routes/web.php` | Ruta `pacientes/{paciente}/planes/{plan}/imprimir` |
| `resources/views/pages/plans/show.blade.php`, `pages/patients/show.blade.php` | Botones de imprimir |
| `tests/Feature/NutriIA/PlanPrintTest.php` | 6 pruebas: contenido, exclusiones, vegetariano, aislamiento |

Ejemplo del resultado: `docs/capturas_impresion/plan_ejemplo.pdf`.
