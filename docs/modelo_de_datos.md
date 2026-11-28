# Modelo de datos — NutriIA (MVP)

14 tablas organizadas en cuatro bloques. Nombres en inglés (convención de Laravel); la interfaz va en español.

![Diagrama entidad-relación](modelo_de_datos.png)

## 1. Nutriólogos y pacientes

| Tabla | Para qué sirve |
| --- | --- |
| `users` | Nutriólogos que usan el sistema (inicio de sesión del starter kit). |
| `patients` | Pacientes de cada nutriólogo. `nutritionist_id` permite que cada nutriólogo vea solo a los suyos (Policies + global scope). Borrado lógico para no perder historial. |
| `patient_excluded_foods` | Alimentos que el paciente no puede o no quiere comer (alergias, intolerancias, gustos). La IA nunca los recibe en la lista de permitidos. |

## 2. Consulta clínica

| Tabla | Para qué sirve |
| --- | --- |
| `consultations` | Cada visita: notas del nutriólogo y el resumen generado por IA, con su estado (sin resumen, borrador, aprobado). |
| `measurements` | Mediciones antropométricas de cada consulta: peso, talla, cintura, cadera, % de grasa. |

## 3. Plan de alimentación (lo calcula el código)

| Tabla | Para qué sirve |
| --- | --- |
| `nutrition_plans` | Fórmula usada, factor de actividad, gasto basal y total calculados por código, meta de kcal ajustable y distribución de macros. |
| `smae_subgroups` | Los 18 subgrupos del SMAE con su aporte promedio por equivalente (tabla 2 del libro). Es una tabla de referencia que se carga con un seeder. |
| `plan_equivalents` | Equivalentes de cada subgrupo en cada tiempo de comida. Es exactamente lo que recibe la IA y contra lo que valida el `MenuValidator`. |
| `foods` | Catálogo de alimentos del SMAE: porción de un equivalente, macros, región y etiqueta vegetariana. Se carga desde `catalogo_prueba.csv`. |

## 4. Menús e IA

| Tabla | Para qué sirve |
| --- | --- |
| `menus` | Menú de un plan. Origen (IA o manual), estado (borrador o aprobado) y si el nutriólogo lo editó después de la IA. |
| `menu_meals` | Cada tiempo de comida del menú con el nombre del platillo. |
| `menu_items` | Alimento y equivalentes dentro de cada tiempo de comida. |
| `ai_generations` | Registro de cada uso de la IA: modelo, intentos, si fue válido a la primera, errores, tokens y tiempo de respuesta. Son las métricas del piloto (sprint 5). |

## Decisiones de diseño

- **Lo clínico no depende de la IA.** El gasto energético, los macros y los equivalentes viven en `nutrition_plans` y `plan_equivalents`, calculados por código. La IA solo llena `menu_items` con ids de `foods`.
- **Todo lo generado por IA nace como borrador.** `menus.status` y `consultations.summary_status` empiezan en `draft` y solo el nutriólogo los aprueba.
- **Métricas desde el primer día.** `ai_generations` y `menus.edited_after_ai` permiten medir en el piloto cuántos menús se aceptan sin cambios, que es la hipótesis principal de Lean Startup.
- **Datos sensibles.** Nombre, teléfono y antecedentes del paciente nunca se envían a la IA; solo el plan y los alimentos permitidos.
