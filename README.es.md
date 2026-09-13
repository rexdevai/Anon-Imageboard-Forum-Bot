# AIF Bot de Telegram

> Bot de Telegram para [Anon Imageboard Forum](https://github.com/rexdevai/anon-imageboard-forum-public) — permite crear hilos y respuestas en un imageboard de WordPress directamente desde Telegram, sin navegador ni login.

**Autor:** Rexdevai 
**Plugin companion:** Anon Imageboard Forum v1.0.0+  
**Stack:** PHP · Telegram Bot API · WordPress REST API  
**Licencia:** Privada / Todos los derechos reservados

---

## ¿Qué hace?

Este bot funciona como un front-end alternativo para el imageboard. Los usuarios autorizados pueden:

- Crear un nuevo hilo mediante un asistente guiado paso a paso
- Navegar hilos existentes (paginados)
- Leer las respuestas de un hilo dentro de Telegram
- Responder a un hilo o citar una respuesta específica
- Todo sin abrir el navegador

Todos los envíos pasan por la REST API del plugin y entran como **pendientes** — el mismo flujo de moderación que los envíos desde la web. Nada se publica sin aprobación del admin.

---

## Cómo funciona

El bot usa un esquema de **webhook**: Telegram envía las actualizaciones entrantes a un archivo PHP en tu servidor (`webhook.php`). Cada mensaje se procesa y la respuesta se envía de vuelta vía la API de Telegram.

El estado de la conversación se almacena en archivos JSON en disco (uno por ID de usuario de Telegram), para que los flujos multi-paso sobrevivan entre mensajes.

### Comandos

| Comando | Descripción |
|---------|-------------|
| `/nuevo` | Inicia el asistente de creación de hilo |
| `/hilos` | Navega los hilos publicados existentes |
| `/cancelar` | Aborta el asistente en cualquier paso |

### Asistente de creación de hilo (`/nuevo`)

```
/nuevo
  → Ingresar título
  → Ingresar contenido
  → Ingresar nombre de autor (o omitir para "Anónimo")
  → Seleccionar país (botones con bandera)
  → Seleccionar categorías (del foro)
  → Ingresar etiquetas (separadas por coma, o omitir)
  → Subir imagen (obligatorio)
  → Confirmar resumen → Enviar
```

### Explorador de hilos (`/hilos`)

```
/hilos
  → Lista de hilos paginada (teclado inline)
  → Seleccionar hilo → Ver detalles del hilo
     → [Responder al hilo] → contenido → imagen (opcional) → confirmar
     → [Ver respuestas] → respuestas paginadas
        → [Citar respuesta] → contenido de respuesta → confirmar
        → [Siguiente/Anterior página]
```

---

## Configuración

### 1. Crear el bot

1. Abre Telegram y escríbele a [@BotFather](https://t.me/BotFather)
2. Envía `/newbot`, sigue los pasos
3. Copia el token que te da BotFather

### 2. Configurar el plugin

En `wp-config.php` de tu sitio WordPress, agrega:
```php
define( 'AIF_BOT_API_KEY', 'tu-clave-secreta-larga' );
```

### 3. Configurar el bot

Copia `config.example.php` a `config.php` y completa:
```php
define( 'BOT_TOKEN',      'tu-token-de-telegram' );
define( 'WP_URL',         'https://tu-sitio-wordpress.com' );
define( 'AIF_API_KEY',    'tu-clave-secreta-larga' );  // igual a AIF_BOT_API_KEY
define( 'ALLOWED_USERS',  [ 123456789 ] );  // tu ID numérico de Telegram
```

Para conocer tu ID de Telegram: escríbele a [@userinfobot](https://t.me/userinfobot)

### 4. Subir y registrar el webhook

Sube la carpeta `bot/` a tu servidor (fuera de la carpeta pública de WordPress está bien, o en un subdirectorio).

Registra el webhook con Telegram (se ejecuta una sola vez):
```
https://api.telegram.org/bot<BOT_TOKEN>/setWebhook?url=https://tu-sitio.com/ruta-al-bot/webhook.php
```

### 5. Verificar

Envíale `/start` a tu bot en Telegram. Si está bien configurado, responderá con los comandos disponibles.

---

## Estructura de archivos

```
bot/
├── webhook.php           Lógica principal del bot — procesa todas las actualizaciones
├── config.php            Tus credenciales (NUNCA subir al repositorio)
├── config.example.php    Plantilla segura para subir al repositorio
├── estados/              Archivos de estado de conversación (JSON por usuario)
│   └── .htaccess         Bloquea acceso web directo a los archivos de estado
└── .gitignore            Excluye config.php y estados/ de Git
```

---

## Seguridad

- Solo los IDs de Telegram listados en `ALLOWED_USERS` pueden interactuar con el bot
- Todas las llamadas a WordPress usan el header `X-AIF-API-Key`
- La API key nunca está en el código — vive en `config.php`, excluido de Git
- Los archivos de estado están en `estados/` con `.htaccess` bloqueando acceso web
- Todo el contenido enviado por el bot entra como `pendiente` y requiere moderación

**Nunca subas `config.php` a ningún repositorio.** Usa `config.example.php` como plantilla.

---

## Requisitos

- PHP 7.4+ con la extensión `curl` habilitada
- URL pública con HTTPS para el endpoint del webhook
- Sitio WordPress con el plugin Anon Imageboard Forum instalado y `AIF_BOT_API_KEY` definido
- Token de bot de Telegram de @BotFather

---

## Créditos

Desarrollado por **Rexdevai**. Construido con la API de Telegram Bot y la REST API de WordPress, con flujos de desarrollo asistidos por IA. Todas las decisiones de producto y diseño de funcionalidades fueron definidas por el autor.

---

*[EN] English version available at [README.md](./README.md)*
