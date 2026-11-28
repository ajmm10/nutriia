# NutriIA — Sprint 3 (9 – 22 nov 2026): gasto energético, macros y plan por equivalentes

Este zip trae **todo el proyecto hasta el sprint 3** (incluye el sprint 2).
Probado con Laravel 13, Livewire 4 y PHP 8.3: **87 pruebas en verde**.

## Si ya tienes el sprint 2 instalado

```bash
cd nutriia
unzip -o ~/Downloads/nutriia_sprint3.zip -d .     # acepta reemplazar
npm install sweetalert2
php artisan migrate
npm run build        # o: composer run dev
php artisan test
```

Si empiezas de cero, sigue `LEEME_SPRINT2.md` y después estos pasos.

## Qué hace

Desde el expediente: **Plan de alimentación → Nuevo plan**.

1. **Gasto energético basal (GEB)** con la última medición del paciente:
   - Mifflin-St Jeor (1990), predeterminada
   - Harris-Benedict (1919)
   - Harris-Benedict revisada por Roza y Shizgal (1984)
   - Owen
   - Captura manual (para Valencia, FAO/OMS, pediátricas o calorimetría, mientras se transcriben del manual)
2. **Gasto energético total (GET)** = GEB × factor de actividad (1.2 a 1.9, editable) y, opcional, + 10 % de efecto térmico.
3. **Meta** = GET + ajuste (negativo para déficit, positivo para superávit).
4. **Macronutrimentos** en %, con sus gramos; deben sumar 100 %.
5. **Equivalentes del SMAE por tiempo de comida** (se pueden agregar, quitar y renombrar tiempos),
   incluidos los grupos combinados. Totales por grupo en vivo.
6. **Plan contra la meta**: kcal, proteínas, lípidos e hidratos con % de adecuación (verde 95–105 %, ámbar fuera).
7. Al guardar: alerta de progreso con "¿Sabías que…?" y botón para ver el plan.
   El plan nuevo queda **vigente** y el anterior pasa a **anterior**. Se puede crear un plan nuevo a partir de otro.

Pacientes menores de 18 años: solo captura manual del GEB, porque las ecuaciones pediátricas aún no están en el sistema.

## Archivos nuevos o modificados

| Archivo | Qué es |
| --- | --- |
| `app/Nutrition/EnergyCalculator.php` | Ecuaciones del GEB, GET y factores de actividad |
| `app/Nutrition/PlanTotals.php` | Sumas del plan con la tabla 2 del SMAE, gramos y adecuación |
| `app/Models/NutritionPlan.php`, `app/Models/Patient.php` | Plan vigente, historial y última medición |
| `app/Policies/NutritionPlanPolicy.php` | Un plan solo lo ve el nutriólogo del paciente |
| `database/migrations/2026_11_09_000001_…` | Guarda peso, talla y edad usados, efecto térmico, ajuste y notas |
| `resources/views/pages/plans/form.blade.php` | Pantalla para elaborar el plan |
| `resources/views/pages/plans/show.blade.php` | Vista del plan guardado |
| `resources/views/pages/patients/show.blade.php` | Sección "Plan de alimentación" en el expediente |
| `resources/js/plan-progress.js`, `resources/js/app.js` | Alertas de progreso (SweetAlert2) |
| `routes/web.php` | Rutas `pacientes/{paciente}/planes/…` |
| `tests/Feature/NutriIA/EnergyCalculatorTest.php`, `NutritionPlanTest.php` | 25 pruebas nuevas |

## Decisiones para defender

- **Todo el cálculo es código con pruebas**: cada ecuación se compara contra un cálculo a mano.
  El plan del caso 1 de la prueba de concepto da 1,445 kcal, igual que en Python.
- **Solo ecuaciones verificadas.** Las que dependen del manual de Palafox y Ledesma (Valencia, FAO/OMS/UNU,
  Schofield, IOM) se agregarán al transcribirlas; mientras, la captura manual cubre esos casos.
- **Se guardan los datos usados en el cálculo** (peso, talla, edad, fórmula, factor), para que el plan
  se pueda explicar aunque después cambien las mediciones.
- **El nutriólogo decide**: el sistema avisa si la adecuación sale de 95–105 %, pero no le impide guardar.
