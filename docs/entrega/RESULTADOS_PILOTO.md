# Resultados del piloto de NutriIA

> Plantilla. No llenar con datos estimados ni de demostración.

## Datos del piloto

| Dato | Valor |
| --- | --- |
| Fecha de inicio | |
| Fecha de fin | |
| Nutriólogos invitados | |
| Nutriólogos que participaron | |
| Modelo de IA | |
| Versión de la app (commit) | |

## Cómo obtener las métricas

En el servidor, con las fechas del piloto:

```bash
php artisan nutriia:metricas --desde=AAAA-MM-DD --hasta=AAAA-MM-DD --csv
cat storage/app/metricas_piloto.csv
cat storage/app/generaciones_piloto.csv
```

Copia cada salida a tu computadora. La fila `todos` es el total; las demás van por id de nutriólogo.

Antes de reportar, comprueba que la latencia sea mayor que 0 (si es 0, se usó la IA simulada) y que no haya pruebas tuyas dentro del periodo.

## Métricas

| Métrica | Columna del CSV | Total | Observaciones |
| --- | --- | --- | --- |
| Menús generados con IA | `generations_total` | | |
| Generaciones fallidas | `generations_failed` | | |
| % válidos a la primera | `valid_first_try_pct` | | |
| % válidos al final | `valid_final_pct` | | |
| Intentos promedio | `avg_attempts` | | |
| Latencia promedio (s) | `avg_latency_s` | | |
| Tokens de entrada (promedio) | `avg_input_tokens` | | |
| Tokens de salida (promedio) | `avg_output_tokens` | | |
| Menús de IA aprobados | `ai_menus_approved` | | |
| % aprobados sin cambios | `ai_approved_unchanged_pct` | | |
| % aprobados con cambios | `ai_approved_changed_pct` | | |
| Minutos hasta aprobar | `avg_minutes_to_approval` | | |
| Menús de IA creados / aprobados | `menus_ai_total` / `menus_ai_approved` | | |
| Menús de platillos creados / aprobados | `menus_auto_total` / `menus_auto_approved` | | |
| Pacientes creados | `patients_created` | | |
| Consultas creadas | `consultations_created` | | |
| Planes creados | `plans_created` | | |

Nota: «Minutos hasta aprobar» va de la creación del menú a su aprobación; incluye el tiempo que la pantalla quedó abierta o sin atender. No es lo mismo que tiempo de trabajo.

## Encuesta de salida

Una columna por participante (sin nombres). Agrega las que necesites.

| Pregunta | Escala | N1 | N2 | N3 | Resumen |
| --- | --- | --- | --- | --- | --- |
| Aceptación: usaría NutriIA en su consulta | 1 (nada) a 5 (totalmente) | | | | |
| Confianza en los menús propuestos | 1 a 5 | | | | |
| Minutos para hacer un menú **sin** NutriIA | minutos | | | | |
| Minutos para hacer un menú **con** NutriIA | minutos | | | | |
| Tiempo ahorrado | diferencia | | | | |
| Facilidad de uso | 1 (muy difícil) a 5 (muy fácil) | | | | |
| ¿Pagaría por usarla? | sí / no / tal vez | | | | |
| ¿Cuánto al mes? | MXN | | | | |
| Lo más útil | abierta | | | | |
| Lo que cambiaría | abierta | | | | |

## Conclusiones

**Calidad de la IA**
- ¿Qué proporción de propuestas fue válida a la primera y al final? ¿Qué errores se repitieron?
- ¿Sirvió el reintento?

**Aceptación**
- ¿Se aprobaron los menús? ¿Cuántos sin cambios?
- ¿Qué cambiaban con más frecuencia y por qué?

**Tiempo y utilidad**
- ¿Hubo ahorro de tiempo según la encuesta? ¿Es coherente con los minutos medidos?
- ¿Se prefirió el menú con IA o el de platillos?

**Negocio**
- ¿Pagarían? ¿Cuánto? ¿Qué falta para que paguen?

**Límites del estudio**
- ¿Cuántos participantes y cuánto duró? ¿Qué no se puede concluir con esa muestra?

**Siguientes pasos**
- ¿Qué tres cambios harías primero y con qué evidencia?
