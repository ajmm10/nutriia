# Manual de usuario de NutriIA

Para nutriólogas y nutriólogos. NutriIA te ayuda a llevar expedientes, calcular planes de alimentación y armar menús. **La IA sugiere y tú decides; la IA nunca calcula.**

El menú principal está a la izquierda. En el celular se abre con el botón de las tres rayas.

| Menú | Para qué |
| --- | --- |
| Inicio | Resumen y consultas recientes |
| Pacientes | Expedientes, consultas, planes y menús |
| Métricas | Cómo te ha ido con la IA |
| Perfil profesional | Tu cédula |

Tu nombre (abajo a la izquierda; arriba a la derecha en el celular) abre **Configuración** y **Cerrar sesión**.

## 1. Entrar

Abre la dirección de la app y escribe tu correo y la contraseña temporal que te entregaron. No hay registro público: las cuentas las crea el administrador.

**Cambia tu contraseña** la primera vez: **Configuración → Seguridad** (puede pedirte confirmar la actual). Ahí mismo puedes activar la verificación en dos pasos o una llave de acceso.

No cambies tu correo en Configuración sin avisar al administrador: la cuenta queda sin verificar y, si la app no tiene servicio de correo, no podrás entrar.

> **No uses «Eliminar cuenta»** (Configuración → Perfil): borra tu cuenta con todos tus pacientes y no se puede deshacer.

## 2. Perfil profesional y cédula

En **Perfil profesional** escribe tu cédula (números, letras y guiones) y pulsa **Guardar**. Aparece en el encabezado y la firma de los planes impresos. Tu nombre se cambia en **Configuración → Perfil**.

## 3. Pacientes

En **Pacientes** ves solo los tuyos y puedes buscar por nombre.

**Nuevo paciente:** nombre, fecha de nacimiento y sexo son obligatorios. También puedes capturar teléfono, correo, ocupación, objetivo, preferencia regional (sin preferencia o comida yucateca), si es ovolactovegetariano, antecedentes médicos y notas.

> El **objetivo** se envía a la IA. Escribe solo el objetivo («bajar de peso»), nunca nombres ni otros datos personales.

Al abrir un paciente entras a su **expediente**: peso actual, IMC, cintura, % de grasa, evolución del peso (con dos o más consultas), consultas, plan, datos y antecedentes. Desde ahí puedes **Editar datos** o **Eliminar** el paciente (se oculta de tu lista; el historial se conserva).

## 4. Alergias y alimentos excluidos

En el expediente, sección **Alimentos excluidos**:

1. Escribe al menos 2 letras del alimento y elígelo de la lista.
2. Elige el motivo: alergia, intolerancia, no le gusta u otro.
3. Pulsa **Agregar**. Para quitarlo, usa la ✕.

Los alimentos excluidos no se ofrecen a la IA, no aparecen en los menús de platillos ni en la lista de intercambio impresa. Las alergias se muestran como etiqueta roja junto al nombre.

La exclusión es **por alimento**: si la alergia abarca varios (por ejemplo, distintos lácteos), agrega cada uno. Revisa siempre el menú antes de aprobarlo.

## 5. Consultas y mediciones

En el expediente, **Nueva consulta**:

- Fecha y hora, motivo y notas.
- **Peso y talla** (obligatorios); cintura, cadera y % de grasa (opcionales).

El IMC y el índice cintura-cadera se calculan mientras escribes. En una consulta nueva se copia la talla anterior. Para corregir o borrar una consulta, pulsa **Abrir** en la tabla.

## 6. Plan de alimentación

En el expediente, **Nuevo plan**. Se usan el peso y la talla de la última medición.

**1. Gasto energético**

- **Ecuación:** Mifflin-St Jeor (predeterminada), Harris-Benedict, Harris-Benedict revisada por Roza y Shizgal, Owen o **captura manual** del GEB. Para menores de 18 años solo hay captura manual.
- **Factor de actividad:** 1.2 sedentario, 1.375 ligera, 1.55 moderada, 1.725 intensa, 1.9 muy intensa; o escribe otro entre 1 y 2.5.
- **Sumar efecto térmico (10 %)**, si lo usas.
- **Ajuste (kcal):** negativo para déficit, positivo para superávit. La meta no puede quedar por debajo de 800 kcal.

**2. Macronutrimentos:** porcentajes de proteínas, lípidos e hidratos. Deben sumar 100 %.

**3. Equivalentes por tiempo de comida (SMAE):** captura en múltiplos de 0.5. Puedes renombrar, agregar o quitar tiempos. **Sugerir equivalentes** llena la tabla a partir de tu meta (es un cálculo fijo, sin IA) y **reemplaza** lo que hubiera; ajústalo a tu criterio.

**4. Plan contra la meta:** muestra la adecuación de energía y macros. En verde, de 95 % a 105 %.

Termina con **Guardar plan**, o con **Crear plan con platillos** para guardar y armar además un menú de platillos.

El plan nuevo queda **Vigente** y el anterior pasa a **Anterior**. Un plan guardado no se edita: usa **Nuevo plan a partir de este**.

## 7. Menú de platillos (sin IA)

En la pantalla del plan, sección **Menús**, pulsa **Crear menú de platillos**. Usa platillos yucatecos y del catálogo SMAE, respeta exclusiones y vegetarianismo, y suma exactamente los equivalentes del plan.

**Generar otro menú de platillos** reemplaza el borrador de platillos anterior (no toca los aprobados ni los de IA).

## 8. Menú con IA

**Proponer.** En la pantalla del plan, **Proponer menú con IA**. Puede tardar. El sistema revisa la propuesta contra tu plan y, si falla, pide una corrección una vez. Si aun así no cumple, **no se guarda nada** y verás el motivo.

Proponer otro menú **reemplaza el borrador de IA anterior**, incluso si ya lo habías ajustado.

**Revisar.** Se abre la pantalla **Revisar menú** (también con **Revisar y aprobar** desde el plan):

- **Errores** (rojo): el menú no cumple con el plan y no se puede aprobar.
- **Conviene revisar** (ámbar): avisos, como un alimento muy repetido o calorías que se alejan más de 10 %.
- **Menú contra la meta:** energía y macros calculados por el sistema.

**Cambiar alimentos.** Pulsa **Cambiar**, elige otro del mismo grupo y confirma; se conservan los equivalentes. Para renombrar un platillo, edita su nombre y sal del campo. No se pueden agregar ni quitar alimentos ni cambiar sus equivalentes: para eso crea otro plan.

**Aprobar.** Pulsa **Aprobar menú** y confirma. Un menú aprobado ya no se edita.

**Descartar.** **Descartar borrador** borra el menú.

Los menús de platillos se revisan y aprueban en la misma pantalla.

## 9. Imprimir

Pulsa **Imprimir plan** (en el plan o en el menú aprobado) y después **Imprimir o guardar PDF**. La hoja incluye tus datos, los del paciente, alimentos que no debe consumir, últimas mediciones, plan, menú y lista de intercambio.

Se incluye el último menú **aprobado**. Si no hay ninguno, sale el último borrador marcado «Borrador, sin aprobar».

La hoja contiene datos de salud: entrégala y guárdala con cuidado.

## 10. Métricas

En **Métricas** elige **Últimos 7 días**, **Últimos 30 días** o **Todo**. Ves solo tus datos: menús generados y fallidos, porcentaje válido, intentos, latencia, tokens, aprobados con y sin cambios, minutos hasta aprobar, comparación con los menús de platillos, pacientes, consultas, planes y las últimas 20 generaciones (solo iniciales). Cada tarjeta explica su cifra.

## Preguntas frecuentes

**¿La IA decide el plan?** No. Las calorías, macros y equivalentes los calcula el sistema con tus datos. La IA solo propone qué alimentos usar.

**¿La IA ve el nombre de mi paciente?** No. Recibe sexo, edad, objetivo, si es vegetariano, preferencia regional, alimentos excluidos, el plan y la lista de alimentos permitidos.

**No puedo calcular el plan.** Registra una consulta con peso y talla, o usa captura manual.

**El botón «Aprobar menú» está apagado.** Corrige los errores en rojo.

**La IA no logró un menú o no respondió.** No se guardó nada. Intenta de nuevo o usa el menú de platillos.

**Olvidé mi contraseña.** Si la app no tiene correo configurado, pide una nueva al administrador.

**¿Hay resumen de consultas con IA?** No en esta versión.
