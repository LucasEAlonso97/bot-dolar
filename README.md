# 💵 Bot del Dólar — Telegram + PHP + MySQL

Bot de Telegram que te pasa la cotización del dólar en Argentina, te avisa cuando llega al precio que quieras y te manda un resumen todos los días. Está hecho en PHP puro, sin frameworks ni Composer.

## Qué hace

| Comando | Qué hace |
|---|---|
| `/dolar` | Todas las cotizaciones (oficial, blue, MEP, CCL, cripto, tarjeta, mayorista) con la variación contra ayer |
| `/blue` `/oficial` `/mep` `/ccl` `/cripto` `/tarjeta` `/mayorista` | Una cotización con detalle y brecha |
| `/brecha` | Diferencia de cada dólar con el oficial |
| `/convertir 100` | US$ 100 a pesos (por defecto, blue) |
| `/convertir 100 mep` | Lo mismo con otro dólar |
| `/convertir 150000 pesos` | Cuántos dólares comprás con esa plata |
| `/alerta blue > 1700` | Te avisa cuando el blue supere $1.700 |
| `/alerta mep < 1500` | Te avisa cuando el MEP baje de $1.500 |
| `/alertas` | Ver tus alertas y borrarlas con un botón |
| `/resumen 9:00` | Te manda las cotizaciones todos los días a esa hora (`/resumen off` lo apaga) |

Además tiene un teclado con botones, un botón para actualizar cada cotización y funciona en grupos.

Los montos se pueden escribir como quieras: `1700`, `1.700`, `1700,50` o `150k`.

## Instalación

### 1. Crear el bot en Telegram y sacar el token

1. En Telegram buscá **@BotFather** (tiene el tilde azul de verificado).
2. Mandale `/newbot`.
3. Te pide un **nombre** (el que se ve, por ejemplo `Dólar Hoy`) y un **usuario**, que tiene que terminar en `bot` (por ejemplo `lucas_dolar_bot`).
4. Te responde con un **token** parecido a `123456789:AAH...`. Ese es tu token.

> ⚠️ El token es como la contraseña del bot: con él, cualquiera lo controla. No lo subas a GitHub ni lo compartas. Si se filtra, en @BotFather usá `/revoke` para generar uno nuevo.

### 2. Crear la base de datos

Importá `database.sql` desde phpMyAdmin, o por consola:

```bash
mysql -u root -p < database.sql
```

### 3. Configurar

Copiá `config.local.example.php` como `config.local.php` y completalo:

```php
<?php
return [
    'token'   => '123456789:AAH...tu-token',
    'db_user' => 'root',
    'db_pass' => '',
];
```

`config.local.php` está en `.gitignore`, así que tu token no se sube a GitHub. Las demás opciones (intervalo de alertas, máximo de alertas, zona horaria) están en `config.php`.

### 4. Correrlo

```bash
php bot.php
```

Vas a ver algo así:

```
[28/11 19:04:39] Bot @lucas_dolar_bot funcionando. Escribile en Telegram: https://t.me/lucas_dolar_bot
```

Entrá al link, tocá **Iniciar** y listo. El bot funciona mientras esa consola esté abierta; con `Ctrl+C` lo cortás.

**Requisitos:** PHP 8.1 o más nuevo con las extensiones `curl`, `pdo_mysql` y `mbstring` (XAMPP las trae), y MySQL o MariaDB.

> En Windows con XAMPP: abrí la consola desde el panel de XAMPP (botón **Shell**) o usá `C:\xampp\php\php.exe bot.php`.

## Dejarlo corriendo en Windows (sin ventanas)

En la carpeta `windows/` hay scripts para usar tu PC como servidor. Se usan con doble clic desde el Explorador:

| Archivo | Qué hace |
|---|---|
| `iniciar.bat` | Prende MySQL (si está apagado) y el bot en segundo plano. Podés cerrar todo y sigue andando. |
| `detener.bat` | Apaga el bot (MySQL queda prendido). |
| `estado.bat` | Muestra si el bot y MySQL están andando, y las últimas líneas del log. |
| `activar-inicio-automatico.bat` | Hace que el bot arranque solo cada vez que iniciás sesión en Windows. |
| `desactivar-inicio-automatico.bat` | Deshace lo anterior. |

- **Si el bot se cae** (se cortó internet, se reinició el router, un error), el servicio lo vuelve a levantar solo. Si se cae enseguida, espera cada vez más entre intentos (hasta 5 minutos), así no queda reintentando sin parar.
- **Todo queda en `bot.log`**, en la carpeta del proyecto. Cuando pasa de 5 MB se renombra a `bot.old.log` y empieza uno nuevo.
- **Si XAMPP no está en `C:\xampp`**, creá la variable de entorno `XAMPP_DIR` con la carpeta donde está.
- **No lo corras dos veces.** Si tenés el bot en segundo plano, no lo abras también con `php bot.php` en VS Code: Telegram no deja que dos programas lean el mismo bot a la vez (en el log vas a ver errores de "Conflict"). Para probar cambios, primero usá `detener.bat`.

## Cómo funciona

```
bot.php            Loop principal: recibe mensajes y cada 2 minutos revisa alertas
bootstrap.php      Carga la config y el autoload
config.php         Opciones (lee config.local.php y variables de entorno)
database.sql       Tablas: usuarios, alertas, cotizaciones, estado
src/
  Telegram.php     Cliente de la Bot API (sendMessage, getUpdates, botones...)
  DolarApi.php     Trae cotizaciones de dolarapi.com con caché de 60 s
  Bot.php          Interpreta comandos y botones
  Mensajes.php     Arma los textos de respuesta
  Tareas.php       Revisa alertas y manda resúmenes diarios
  Repositorio.php  Todas las consultas SQL
  Formato.php      Montos y fechas al estilo argentino
tests/
  probar.php       Pruebas de punta a punta
  servidor_falso.php  Simula Telegram y dolarapi para las pruebas
```

- **Long polling:** el bot le pregunta a Telegram "¿hay mensajes nuevos?" y espera hasta 25 segundos la respuesta. Por eso no necesita hosting, dominio ni HTTPS.
- **Alertas:** cada 2 minutos baja las cotizaciones, las guarda en el historial y revisa las alertas. Cada alerta avisa una sola vez.
- **Variación diaria:** compara el precio actual con el último que se guardó el día anterior. La primera vez que lo corrés no hay historial, así que la variación aparece recién al día siguiente.
- **Si se corta algo:** si se cae dolarapi, usa el último dato que tiene. Si MySQL corta la conexión, se reconecta solo. Si alguien bloquea al bot, deja de mandarle mensajes.
- **Sin repeticiones:** el bot guarda en MySQL el último mensaje procesado, así que si lo reiniciás no vuelve a responder mensajes viejos.

## Pruebas

```bash
php tests/probar.php
```

Corre 39 pruebas contra un Telegram simulado (no hace falta internet ni token). Usa una base `bot_dolar_test` que crea y borra sola, así que el usuario de MySQL necesita permiso para crear bases de datos.

## Créditos

Cotizaciones de [dolarapi.com](https://dolarapi.com), API gratuita y sin registro.
