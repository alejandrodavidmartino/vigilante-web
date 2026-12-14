# Vigilante web

[![tests](https://github.com/alejandrodavidmartino/vigilante-web/actions/workflows/tests.yml/badge.svg)](https://github.com/alejandrodavidmartino/vigilante-web/actions/workflows/tests.yml)

Vigila páginas web y te avisa cuando cambian. Le das una URL, opcionalmente un
selector CSS (`.precio`, `#convocatorias`) y cada cuánto mirar; un script de
cron descarga la página, se queda con el texto que importa, lo compara con la
versión anterior y, si ha cambiado, guarda la nueva versión y te manda un
email o un mensaje de Telegram con el diff.

Hecho en **PHP 8 sin framework**, con MySQL (o SQLite) y Composer.

![Diff de un cambio de precio](docs/diff.jpg)

## Qué hace

- **Cuentas de usuario**: registro y login con `password_hash`, sesiones con
  cookie `HttpOnly`/`SameSite`, regeneración del id al entrar, token CSRF en
  todos los formularios y bloqueo tras 5 intentos fallidos en 15 minutos.
- **Vigilancias**: URL, selector CSS opcional, frecuencia en minutos, umbral de
  cambio en %, reglas para ignorar ruido y canales de aviso. Botón
  *Previsualizar el texto* para ver exactamente qué se va a comparar antes de
  guardar.
- **Comprobación por cron** (`bin/check.php`):
  - descarga con cURL: timeouts, user-agent propio, compresión, límite de
    tamaño, reintentos con espera creciente ante errores de red, 429 y 5xx,
    y un intervalo mínimo entre peticiones al mismo dominio;
  - extracción con `DOMDocument` + `DOMXPath`, traduciendo el selector CSS a
    XPath (`src/Extract/CssToXPath.php`); quita scripts, estilos y elementos
    ocultos y deja una línea por bloque visual;
  - filtro de ruido: fechas, horas, «hace 5 minutos», contadores de visitas y
    tokens aleatorios se sustituyen por marcadores para que no disparen avisos;
  - hash SHA-256 del texto; si cambia y supera el umbral, nueva versión y aviso.
- **Historial con diff** línea a línea (LCS propio, sin dependencias): añadido
  en verde, quitado en rojo, con contexto plegable o texto completo.
- **Avisos** por email (PHPMailer, cualquier SMTP) y por Telegram (API HTTP de
  bots). Si una vigilancia falla 3 veces seguidas también avisa.
- **Feed RSS** por vigilancia con un enlace secreto, para seguirla desde
  cualquier lector.
- **Seguridad de las descargas**: solo `http`/`https` y solo IP públicas. Cada
  redirección se valida y la IP comprobada se fija en cURL (`CURLOPT_RESOLVE`)
  para que no se pueda usar el vigilante para leer la red interna (SSRF).

## Arrancar con Docker

```bash
git clone https://github.com/alejandrodavidmartino/vigilante-web.git
cd vigilante-web
docker compose up -d --build
```

- App: <http://localhost:8080>: crea una cuenta y añade una vigilancia.
- Mailpit: <http://localhost:8025>: aquí llegan los emails de aviso.

El servicio `cron` ejecuta `bin/check.php` cada minuto. Para Telegram, exporta
`TELEGRAM_BOT_TOKEN` antes de `docker compose up`.

## Arrancar sin Docker

Requisitos: PHP 8.1 o superior con `curl`, `dom`, `mbstring` y `pdo_sqlite` o
`pdo_mysql`, y Composer.

```bash
composer install
cp .env.example .env          # en Windows: copy .env.example .env
php bin/install.php           # crea las tablas
composer serve                # http://localhost:8080
```

Por defecto usa SQLite en `var/vigilante.sqlite`, así que no hace falta instalar
nada más. Para MySQL crea la base de datos y cambia `DB_DSN`, `DB_USER` y
`DB_PASS` en `.env` (el schema está en `database/schema.mysql.sql`).

### Programar las comprobaciones

Linux o macOS (`crontab -e`):

```cron
* * * * * php /ruta/a/vigilante-web/bin/check.php >> /ruta/a/vigilante-web/var/check.log 2>&1
```

Windows (Programador de tareas), desde PowerShell:

```powershell
schtasks /Create /SC MINUTE /MO 1 /TN "Vigilante web" /TR "C:\ruta\php.exe C:\ruta\vigilante-web\bin\check.php"
```

El script se ejecuta cada minuto, pero cada vigilancia solo se comprueba cuando
le toca según su frecuencia. Un cerrojo evita que dos pasadas se solapen.

```bash
php bin/check.php           # las que tocan ahora
php bin/check.php --id=3    # una concreta, toque o no
php bin/check.php --all     # todas las activas
```

### Avisos

- **Email**: rellena `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`
  y `MAIL_ENCRYPTION` (`tls`, `ssl` o vacío). Los avisos van al email de la
  cuenta.
- **Telegram**: crea un bot con [@BotFather](https://t.me/BotFather), pon el
  token en `TELEGRAM_BOT_TOKEN`, escribe al bot y pon tu id de chat en la
  vigilancia (lo puedes ver en
  `https://api.telegram.org/bot<TOKEN>/getUpdates`). También sirve un
  `@canal` en el que el bot sea administrador.

## Cómo decide si algo ha cambiado

1. Se descarga la página y se convierte a UTF-8 (cabecera o `<meta charset>`).
2. Se extrae el texto del selector (o de todo el `<body>`), una línea por bloque.
3. Se aplica el filtro de ruido y las reglas propias de la vigilancia: texto
   literal o expresión regular entre barras, una por línea, p. ej.
   `/Quedan \d+ unidades/`.
4. Se calcula el SHA-256. Igual que la última versión: nada que hacer.
5. Si es distinto, el % de cambio es *líneas añadidas + quitadas* entre *líneas
   de las dos versiones*: cambiar 1 línea de 10 da un 10 %. Por debajo del
   umbral no se guarda nada, así que los cambios pequeños se van acumulando
   hasta superarlo.
6. Por encima: nueva versión, aviso y entrada en el RSS.

La primera comprobación solo guarda la versión de partida. Si el selector deja
de existir o la página da error, se registra el error en vez de guardar una
versión vacía.

> El filtro de ruido trata como fecha cualquier fecha del texto, también un
> «plazo hasta el 20 de diciembre». Si en tu caso esas fechas son justo lo que
> quieres vigilar, desactiva *Ignorar fechas…* en la vigilancia.

## Tests

```bash
composer test
```

PHPUnit cubre el traductor de selectores, el extractor (con HTML de ejemplo en
`tests/fixtures/`, incluidas páginas en ISO-8859-1), el filtro de ruido, el diff,
el bloqueo de URL internas, el router, la validación del formulario, el RSS y el
ciclo completo del comprobador con SQLite en memoria y una web falsa. GitHub
Actions los pasa en PHP 8.1 a 8.4.

## Estructura

```
bin/            check.php (cron) e install.php (tablas)
database/       schema para MySQL y SQLite
public/         index.php (front controller) y CSS
src/
  Extract/      CssToXPath, Extractor, NoiseFilter
  Fetch/        CurlFetcher, UrlGuard (SSRF), DomainThrottle, Encoding
  Diff/         LineDiff (LCS) y DiffFormatter (HTML y texto)
  Monitor/      Checker: descarga → extracción → comparación → aviso
  Notify/       EmailNotifier, TelegramNotifier, Dispatcher
  Storage/      PDO y repositorios
  Http/         router, sesión/CSRF, controladores y validación
  Feed/         RSS 2.0
templates/      vistas en PHP plano
tests/          PHPUnit + fixtures HTML
```

## Ideas pendientes

- Renderizar páginas que se pintan con JavaScript (Chrome headless).
- Vigilar atributos además de texto (`href` de un PDF, `src` de una imagen).
- Ventana de silencio nocturno para los avisos.

## Licencia

MIT
