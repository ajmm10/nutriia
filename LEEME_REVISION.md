# NutriIA — Revisión del flujo (28 nov 2026)

Se recorrieron todas las pantallas en escritorio, celular (390 px) y modo oscuro.
**96 pruebas en verde.**

## Correcciones
| Problema | Solución |
| --- | --- |
| La raíz `/` mostraba la página de bienvenida de Laravel (en inglés) | Lleva al login, o al inicio si ya hay sesión |
| Login, registro, contraseña, configuración y errores en inglés (y el mensaje "auth.failed") | Traducción al español en `lang/es.json` y `lang/es/*.php` |
| Mensajes de validación en inglés ("The name field is required") | `lang/es/validation.php` |
| El navegador mostraba sus propios avisos ("Please fill out this field") | Formularios con validación del servidor, en español |
| En celular, el expediente se desbordaba a lo ancho por la tabla de consultas | Columna con `min-w-0` |
| El logo era el de Laravel | Ícono de hoja de NutriIA |
| "Pacientes" no se marcaba en el menú dentro de los planes | Corregido |
| No había dónde capturar la cédula que sale en el plan impreso | Nueva pantalla **Perfil profesional** en el menú |

## Instalación
Dentro de tu carpeta `nutriia`:
```bash
unzip -o ~/Downloads/nutriia_revision.zip -d .
php artisan view:clear
php artisan test
```
Verifica que en `.env` diga `APP_LOCALE=es`. No hay migraciones nuevas.

Nota: se reemplazan dos pruebas del kit (`tests/Feature/ExampleTest.php` y
`tests/Feature/Settings/SecurityTest.php`) para que funcionen en español.
