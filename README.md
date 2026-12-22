# 💵 Bot del Dólar — Telegram + PHP + MySQL

Bot de Telegram que te pasa la cotización del dólar en Argentina, te avisa cuando llega al precio que quieras y te manda un resumen todos los días. Está hecho en PHP puro, sin frameworks ni Composer.

## Qué hace

| Comando | Qué hace |
|---|---|
| `/dolar` | Todas las cotizaciones (oficial, blue, MEP, CCL, cripto, tarjeta, mayorista) con la variación contra ayer |
| `/blue` `/oficial` `/mep` `/ccl` `/cripto` `/tarjeta` `/mayorista` | Una cotización con detalle y brecha |
| `/brecha` | Diferencia de cada dólar con el oficial |
| `/semana` · `/semana mep` | Cómo se movió en los últimos 7 días, con un minigráfico ▁▃▅▇, mínimo y máximo |
| `/convertir 100` | US$ 100 a pesos (por defecto, blue) |
| `/convertir 100 mep` | Lo mismo con otro dólar |
| `/convertir 150000 pesos` | Cuántos dólares comprás con esa plata |
| `/alerta blue > 1700` | Te avisa cuando el blue supere $1.700 |
| `/alerta mep < 1500` | Te avisa cuando el MEP baje de $1.500 |
| `/alerta blue +2%` | Te avisa si el blue sube 2% en el día (`-2%` si baja, `2%` para cualquier lado) |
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

En la carpeta `windows/` hay scripts para usar tu PC como servidor. Se usan con doble clic:

| Archivo | Qué hace |
|---|---|
| `activar-inicio-automatico.bat` | **Usalo una vez.** Instala MySQL de XAMPP como servicio de Windows, crea la tarea "Bot del Dolar" en el Programador de tareas y prende el bot. Pide permiso de administrador. |
| `iniciar.bat` | Prende el bot en segundo plano (si ya está andando, no hace nada). |
| `detener.bat` | Apaga el bot. MySQL queda prendido. |
| `estado.bat` | Muestra si el bot y MySQL están andando, y las últimas líneas del log. |
| `desactivar-inicio-automatico.bat` | Borra la tarea programada: el bot deja de arrancar solo. |

Cómo funciona por dentro, sin trucos:

- **MySQL** queda instalado como servicio de Windows, la forma oficial de XAMPP. Arranca solo con la compu.
- **El bot** corre con `php-win.exe`, el PHP de XAMPP pensado para correr sin ventana, en modo `php bot.php --servicio`.
- **El arranque automático** es una tarea del Programador de tareas que se ejecuta al iniciar sesión, 30 segundos después, para darle tiempo a internet. La tarea no tiene el límite de 3 días que Windows pone por defecto y no se corta si la notebook pasa a batería.
- **Si algo falla al arrancar** (sin internet, MySQL todavía apagado), el bot reintenta solo, esperando cada vez más, hasta 5 minutos.
- **Todo queda en `bot.log`.** Cuando pasa de 5 MB se renombra a `bot.old.log`.
- **No pueden correr dos bots a la vez.** Si el bot está en segundo plano y corrés `php bot.php` en VS Code, te avisa que primero lo detengas, porque Telegram no deja que dos programas lean el mismo bot.
- **Si XAMPP no está en `C:\xampp`**, creá la variable de entorno `XAMPP_DIR` con la carpeta donde está.

También podés ver el estado desde la consola con `php bot.php --estado`.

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
- **Alertas:** cada 2 minutos baja las cotizaciones, las guarda en el historial y revisa las alertas. Las de precio avisan una sola vez y se desactivan. Las de porcentaje comparan contra el cierre del día anterior, avisan como máximo una vez por día y siguen activas.
- **Historial:** `/semana` usa las cotizaciones que el bot fue guardando. Si la compu estuvo apagada algunos días, esos días no aparecen.
- **Actualizaciones sin SQL a mano:** si tenés una base de una versión anterior, al arrancar el bot agrega solo las columnas nuevas.
- **Variación diaria:** compara el precio actual con el último que se guardó el día anterior. La primera vez que lo corrés no hay historial, así que la variación aparece recién al día siguiente.
- **Si se corta algo:** si se cae dolarapi, usa el último dato que tiene. Si MySQL corta la conexión, se reconecta solo. Si alguien bloquea al bot, deja de mandarle mensajes.
- **Sin repeticiones:** el bot guarda en MySQL el último mensaje procesado, así que si lo reiniciás no vuelve a responder mensajes viejos.

## Pruebas

```bash
php tests/probar.php
```

Corre 60 pruebas contra un Telegram simulado (no hace falta internet ni token). Usa una base `bot_dolar_test` que crea y borra sola, así que el usuario de MySQL necesita permiso para crear bases de datos.

## Créditos

Cotizaciones de [dolarapi.com](https://dolarapi.com), API gratuita y sin registro.
