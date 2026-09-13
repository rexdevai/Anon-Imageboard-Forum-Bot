<?php
/**
 * AIF Telegram Bot — Configuración
 * Copia este archivo como config.php, completa los valores y NUNCA lo subas al repositorio.
 * Agrega config.php a tu .gitignore.
 */

// Token de BotFather (obtenido al crear el bot en @BotFather en Telegram)
define( 'BOT_TOKEN', 'TU_TOKEN_AQUI' );

// URL de tu WordPress sin slash al final
define( 'WP_URL', 'https://tu-sitio.com' );

// La misma clave definida en wp-config.php como: define( 'AIF_BOT_API_KEY', '...' );
define( 'AIF_API_KEY', 'TU_CLAVE_API_AQUI' );

// Tu ID numérico de Telegram (usa @userinfobot para averiguarlo)
define( 'ALLOWED_USERS', [
    123456789, // reemplaza con tu ID real
] );

// Directorio para guardar estados de conversación (no cambiar)
define( 'STATE_DIR', __DIR__ . '/estados/' );
