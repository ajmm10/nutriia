# Publicar NutriIA en internet

Guía paso a paso para alguien que nunca ha publicado una app Laravel.

- **Opción recomendada:** [Laravel Cloud](#opción-a-laravel-cloud-recomendada).
- **Alternativa:** [Railway](#opción-b-railway).

Los dos servicios cobran. Revisa sus precios antes de empezar. Los nombres de botones y menús se consultaron en su documentación en diciembre de 2026 y pueden cambiar; si algo no coincide, busca la opción equivalente.

> **La llave de la API de Anthropic** se crea **nueva** para producción, **solo** vive en las variables del servidor y **nunca** se sube a Git, ni se pega en chats, capturas o documentos. Si se filtra, bórrala en la consola de Anthropic y crea otra.

---

## 0. Antes de empezar (en tu computadora)

Necesitas PHP 8.4, Composer, Node 22 o superior y Git.

1. Comprueba que todo funciona:

   ```bash
   php artisan test
   npm ci && npm run build
   ```

2. Guarda tus cambios en Git:

   ```bash
   git status          # revisa que NO aparezca ningún .env ni archivos con datos personales
   git add -A
   git commit -m "Versión para publicar"
   ```

3. Sube tus cambios al repositorio **privado** [ajmm10/nutriia](https://github.com/ajmm10/nutriia), que ya está creado y conectado como `origin`:

   ```bash
   git push
   ```

   En la pestaña **Actions** del repositorio, espera a que la ejecución `tests` termine en verde antes de publicar.

4. Genera la clave de la aplicación y guárdala para las variables de entorno:

   ```bash
   php artisan key:generate --show
   ```

5. Crea la llave nueva de la API en [console.anthropic.com](https://console.anthropic.com) y define ahí un límite de gasto.

---

## Variables de entorno

Se capturan en el panel del servicio, nunca en un archivo del repositorio.

| Variable | Valor | Para qué |
| --- | --- | --- |
| `APP_NAME` | `NutriIA` | Nombre visible |
| `APP_ENV` | `production` | Apaga los datos demo y el registro público |
| `APP_DEBUG` | `false` | **Siempre `false`.** Con `true`, un error muestra código y datos en pantalla |
| `APP_KEY` | `base64:...` (paso 0.4) | Cifrado de sesiones. No la cambies después |
| `APP_URL` | `https://tu-dominio` | Dirección pública |
| `APP_LOCALE` | `es` | Idioma |
| `APP_FALLBACK_LOCALE` | `es` | Idioma de respaldo |
| `APP_FAKER_LOCALE` | `es_MX` | Datos de ejemplo |
| `APP_TIMEZONE` | `America/Merida` | Hora de consultas y aprobaciones |
| `DB_CONNECTION` | `mysql` | Base de datos (las demás `DB_*` dependen del servicio) |
| `NUTRIIA_AI_PROVIDER` | `anthropic` | **Importante:** si falta, usa la IA simulada y las métricas del piloto no sirven |
| `ANTHROPIC_API_KEY` | tu llave nueva | Acceso a la IA |
| `NUTRIIA_AI_MODEL` | `claude-sonnet-5-5` | Modelo |
| `NUTRIIA_REGISTRO_PUBLICO` | `false` | Nadie puede crearse una cuenta solo |
| `SESSION_DRIVER` | `database` | Sesiones |
| `SESSION_SECURE_COOKIE` | `true` | La cookie de sesión solo viaja por HTTPS |
| `CACHE_STORE` | `database` | Caché y límite de intentos de login |
| `QUEUE_CONNECTION` | `sync` | La app no usa colas |
| `LOG_LEVEL` | `warning` | Solo avisos y errores |
| `MAIL_MAILER` | `array` (o SMTP) | Ver [Correo](#correo) |

---

## Opción A: Laravel Cloud (recomendada)

1. Entra a [cloud.laravel.com](https://cloud.laravel.com) y elige **+ New application**.
2. **Connect to GitHub**, autoriza solo el repositorio `nutriia`, elige la región más cercana y **Create Application**.
3. En los ajustes generales del entorno elige **PHP 8.4** (o superior) y, si aparece la opción, **Node 22**.
4. En el diagrama del entorno elige **Add database** y crea una base **MySQL** en la misma región. Cloud pone solo los datos de conexión: no escribas `DB_HOST`, `DB_PASSWORD`, etc.
5. En **Environment variables** agrega las variables de la tabla.
6. En **Build commands** (se ejecutan en cada publicación):

   ```bash
   composer install --no-dev --optimize-autoloader
   npm ci && npm run build
   php artisan optimize
   ```

7. En **Deploy commands**:

   ```bash
   php artisan migrate --force
   ```

8. Pulsa **Deploy** y espera. La dirección `*.laravel.cloud` aparece al terminar; ponla en `APP_URL` y vuelve a publicar.
9. Carga el catálogo SMAE **una vez**: pestaña **Commands → Open console**:

   ```bash
   php artisan db:seed --class=SmaeSubgroupSeeder --force
   php artisan db:seed --class=FoodSeeder --force
   ```

Sigue en [Crear a los nutriólogos](#crear-a-los-nutriólogos).

---

## Opción B: Railway

1. En [railway.com/new](https://railway.com/new) elige **Deploy from GitHub repo** y tu repositorio.
2. En el proyecto, **+ New → Database → MySQL**.
3. En el servicio de la app, **Variables**: agrega las de la tabla y además:

   ```
   DB_CONNECTION=mysql
   DB_URL=${{MySQL.MYSQL_URL}}
   TRUSTED_PROXIES=*
   LOG_CHANNEL=stderr
   ```

   `MySQL` debe ser el nombre exacto del servicio de base de datos. `TRUSTED_PROXIES=*` es necesario para que la app genere direcciones `https`.
4. Railway detecta Laravel: instala dependencias, compila los assets, aplica las migraciones al arrancar y guarda la configuración en caché.
   - Si el sitio se ve sin estilos, en **Settings → Build → Custom Build Command** escribe `npm run build`.
   - Si aparece `could not find driver`, agrega la variable `RAILPACK_PHP_EXTENSIONS=pdo_mysql`.
5. En **Settings → Networking → Generate Domain**. Pon esa dirección en `APP_URL` y vuelve a publicar.
6. Carga el catálogo SMAE **una vez**. Instala la [CLI de Railway](https://docs.railway.com/cli), inicia sesión (`railway login`), enlaza el proyecto (`railway link`) y entra al servidor:

   ```bash
   railway ssh
   php artisan db:seed --class=SmaeSubgroupSeeder --force
   php artisan db:seed --class=FoodSeeder --force
   ```

---

## Catálogo y datos demo

- Los dos seeders de arriba cargan **solo** el catálogo (164 alimentos y sus subgrupos). Se pueden repetir sin duplicar.
- **Nunca** ejecutes `DemoSeeder` en producción: crea cuentas con contraseña `password`. `DatabaseSeeder` solo lo llama cuando `APP_ENV=local`.
- **Nunca** ejecutes `migrate:fresh` ni `db:wipe`: borran todos los datos.

## Crear a los nutriólogos

En la consola del servidor (Cloud: **Commands → Open console**; Railway: `railway ssh`):

```bash
php artisan nutriia:crear-nutriologo
```

Pide nombre, correo y cédula (opcional), y muestra la contraseña temporal **una sola vez**.

Para varios a la vez, con un CSV que tenga esta primera línea:

```
nombre,correo,cedula
```

```bash
php artisan nutriia:crear-nutriologo --lista=/tmp/nutriologos.csv
```

El archivo debe estar en el servidor (puedes crearlo en la consola). **No lo subas a Git** y bórralo al terminar. Entrega cada contraseña por un medio privado y pide cambiarla en **Configuración → Seguridad**.

## Correo

Sin un servicio de correo (SMTP), usa `MAIL_MAILER=array`. No uses `log`: escribiría en los registros los enlaces para restablecer contraseñas.

Sin SMTP:

- «¿Olvidaste tu contraseña?» **no envía nada**.
- Si un nutriólogo cambia su correo en Configuración, quedará sin verificar y no podrá entrar a la app. Pídeles que no lo cambien.

Para poner una contraseña nueva a mano (consola del servidor, `php artisan tinker`):

```php
$u = App\Models\User::where('email', 'correo@ejemplo.mx')->firstOrFail();
$u->password = 'una-contraseña-larga-y-nueva';
$u->save();
```

Para recuperar el acceso tras un cambio de correo: `$u->forceFill(['email_verified_at' => now()])->save();`

## Revisar los registros (logs)

- **Cloud:** entorno → **Monitoring → Logs**.
- **Railway:** **View logs** en la publicación, o `railway logs`.

Los errores de base de datos se registran sin los valores de la consulta, y la llave de la API no se escribe en los registros. Aun así, no compartas los registros públicamente.

## Respaldar la base de datos

**Haz un respaldo antes de actualizar y antes de empezar el piloto**, y comprueba al menos una vez que sabes restaurarlo.

- **Cloud:** Organization → Resources → Databases → tu base → **Backups**. Activa los automáticos en **Settings** (mínimo 7 días) y usa **New backup** para uno manual. Al restaurar se crea una base **nueva**; después hay que conectarla al entorno.
- **Railway:** servicio MySQL → pestaña **Backups**. Activa el respaldo diario y crea uno manual cuando lo necesites.

## Actualizar la app

1. En tu computadora: cambia el código, `php artisan test` y `npm run build`.
2. Respalda la base de datos.
3. `git add -A && git commit -m "Descripción del cambio" && git push`.
4. Laravel Cloud publica solo al recibir el `push`. En Railway, revisa que haya empezado una publicación nueva.
5. Entra y comprueba la app.

Si cambias una variable de entorno, vuelve a publicar.

## Exportar las métricas

Los archivos del servidor se borran en cada publicación, así que copia el resultado en el momento:

```bash
php artisan nutriia:metricas --csv
cat storage/app/metricas_piloto.csv
cat storage/app/generaciones_piloto.csv
```

Pega cada salida en un archivo `.csv` en tu computadora.

## Antes de capturar pacientes reales

Los datos de pacientes son datos de salud. Antes del piloto, consulta con tu asesor el aviso de privacidad y el consentimiento que necesitas (en México, la Ley Federal de Protección de Datos Personales en Posesión de los Particulares).

## Lista de verificación final

Con la app publicada y un paciente **de prueba**:

- [ ] La dirección abre con `https` y muestra el inicio de sesión en español, sin «Regístrate».
- [ ] `/register` da error 404.
- [ ] Puedo entrar con una cuenta creada con el comando.
- [ ] Guardo mi cédula en **Perfil profesional**.
- [ ] Creo un paciente y una consulta con peso y talla.
- [ ] Creo un plan con **Sugerir equivalentes**.
- [ ] **Proponer menú con IA** responde (la IA real tarda varios segundos).
- [ ] Reviso el menú y lo apruebo.
- [ ] **Imprimir plan** muestra el plan y el menú.
- [ ] En **Métricas** aparece la generación, con latencia mayor que 0 (si marca 0, está la IA simulada).
- [ ] Borro el paciente de prueba. Sus generaciones siguen contando en las métricas: anota la fecha de inicio del piloto y usa `--desde=`.
