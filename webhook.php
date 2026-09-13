<?php
/**
 * AIF Telegram Bot — webhook.php (v2)
 *
 * Flujos disponibles:
 *   /nuevo  → título → contenido → autor → país → categorías → tags → imagen → confirmar
 *   /hilos  → lista paginada → ver hilo → [responder | ver respuestas]
 *             ver respuestas → paginar → citar respuesta → flujo de respuesta
 */

require_once __DIR__ . '/config.php';

// ── Estado ────────────────────────────────────────────────────────

if ( ! is_dir( STATE_DIR ) ) mkdir( STATE_DIR, 0755, true );

function state_file( int $uid ): string { return STATE_DIR . $uid . '.json'; }

function load_state( int $uid ): array {
    $f = state_file( $uid );
    if ( ! file_exists( $f ) ) return [ 'step' => 'idle' ];
    return json_decode( file_get_contents( $f ), true ) ?: [ 'step' => 'idle' ];
}

function save_state( int $uid, array $s ): void {
    file_put_contents( state_file( $uid ), json_encode( $s ) );
}

function clear_state( int $uid ): void {
    $f = state_file( $uid );
    if ( file_exists( $f ) ) unlink( $f );
}

// ── Telegram API ──────────────────────────────────────────────────

function tg( string $method, array $params = [] ): ?array {
    $ch = curl_init( 'https://api.telegram.org/bot' . BOT_TOKEN . '/' . $method );
    curl_setopt_array( $ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode( $params ),
        CURLOPT_HTTPHEADER     => [ 'Content-Type: application/json' ],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 10,
    ] );
    $res = curl_exec( $ch );
    curl_close( $ch );
    return json_decode( $res, true );
}

// Mensaje con teclado de respuesta (reply keyboard) o sin teclado
// Mensaje con teclado de respuesta (reply keyboard) o sin teclado — HTML parse mode
function msg( int $chat, string $text, array $reply_kb = [] ): ?array {
    $p = [ 'chat_id' => $chat, 'text' => $text, 'parse_mode' => 'HTML' ];
    $p['reply_markup'] = $reply_kb
        ? json_encode( [ 'keyboard' => $reply_kb, 'resize_keyboard' => true, 'one_time_keyboard' => true ] )
        : json_encode( [ 'remove_keyboard' => true ] );
    return tg( 'sendMessage', $p );
}

// Mensaje con inline keyboard — HTML parse mode
function inline_msg( int $chat, string $text, array $kb ): ?array {
    return tg( 'sendMessage', [
        'chat_id'      => $chat,
        'text'         => $text,
        'parse_mode'   => 'HTML',
        'reply_markup' => json_encode( [ 'inline_keyboard' => $kb ] ),
    ] );
}

// Editar mensaje existente con nuevo inline keyboard — HTML parse mode
function edit_inline( int $chat, int $msg_id, string $text, array $kb ): void {
    tg( 'editMessageText', [
        'chat_id'      => $chat,
        'message_id'   => $msg_id,
        'text'         => $text,
        'parse_mode'   => 'HTML',
        'reply_markup' => json_encode( [ 'inline_keyboard' => $kb ] ),
    ] );
}

function answer_cb( string $cb_id, string $toast = '' ): void {
    $params = [ 'callback_query_id' => $cb_id ];
    if ( $toast ) $params['text'] = $toast;
    tg( 'answerCallbackQuery', $params );
}

function get_tg_file_url( string $file_id ): ?string {
    $r = tg( 'getFile', [ 'file_id' => $file_id ] );
    if ( empty( $r['ok'] ) ) return null;
    return 'https://api.telegram.org/file/bot' . BOT_TOKEN . '/' . $r['result']['file_path'];
}

function download_tg_file( string $file_id ): ?array {
    $url = get_tg_file_url( $file_id );
    if ( ! $url ) return null;
    $ch = curl_init( $url );
    curl_setopt_array( $ch, [ CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20 ] );
    $bytes = curl_exec( $ch );
    curl_close( $ch );
    if ( ! $bytes ) return null;
    $ext = pathinfo( parse_url( $url, PHP_URL_PATH ), PATHINFO_EXTENSION ) ?: 'jpg';
    $tmp = tempnam( sys_get_temp_dir(), 'aif_' ) . '.' . $ext;
    file_put_contents( $tmp, $bytes );
    return [ 'path' => $tmp, 'ext' => $ext ];
}

// Enviar foto desde URL externa
function send_photo_url( int $chat, string $url, string $caption = '', array $kb = [] ): ?array {
    $p = [
        'chat_id'    => $chat,
        'photo'      => $url,
        'caption'    => mb_substr( strip_tags( $caption ), 0, 1024 ),
    ];
    if ( $kb ) $p['reply_markup'] = json_encode( [ 'inline_keyboard' => $kb ] );
    return tg( 'sendPhoto', $p );
}

// Truncar texto para no superar límite de Telegram (4096 chars)
function safe_text( string $text, int $limit = 3800 ): string {
    if ( mb_strlen( $text ) <= $limit ) return $text;
    return mb_substr( $text, 0, $limit ) . "\n\n[Texto truncado]";
}



function wp_get( string $path ): ?array {
    $ch = curl_init( WP_URL . '/wp-json/aif/v1' . $path );
    curl_setopt_array( $ch, [ CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15 ] );
    $res = curl_exec( $ch );
    curl_close( $ch );
    return json_decode( $res, true );
}

function wp_post( string $path, array $data, array $curl_files = [] ): array {
    $post = array_merge( $data, $curl_files );
    $ch   = curl_init( WP_URL . '/wp-json/aif/v1' . $path );
    curl_setopt_array( $ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $post,
        CURLOPT_HTTPHEADER     => [ 'X-AIF-API-Key: ' . AIF_API_KEY ],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 30,
    ] );
    $res  = curl_exec( $ch );
    $code = curl_getinfo( $ch, CURLINFO_HTTP_CODE );
    curl_close( $ch );
    return [ 'code' => $code, 'body' => json_decode( $res, true ) ?? [] ];
}

// ── Países ────────────────────────────────────────────────────────

function countries(): array {
    return [
        'VE' => '🇻🇪 Venezuela',  'AR' => '🇦🇷 Argentina',    'MX' => '🇲🇽 México',
        'CO' => '🇨🇴 Colombia',   'CL' => '🇨🇱 Chile',        'PE' => '🇵🇪 Perú',
        'EC' => '🇪🇨 Ecuador',    'BO' => '🇧🇴 Bolivia',      'PY' => '🇵🇾 Paraguay',
        'UY' => '🇺🇾 Uruguay',    'CR' => '🇨🇷 Costa Rica',   'PA' => '🇵🇦 Panamá',
        'GT' => '🇬🇹 Guatemala',  'HN' => '🇭🇳 Honduras',     'SV' => '🇸🇻 El Salvador',
        'NI' => '🇳🇮 Nicaragua',  'DO' => '🇩🇴 R.Dominicana', 'CU' => '🇨🇺 Cuba',
        'PR' => '🇵🇷 Puerto Rico','ES' => '🇪🇸 España',       'US' => '🇺🇸 EE.UU.',
        'BR' => '🇧🇷 Brasil',     'CA' => '🇨🇦 Canadá',       'GB' => '🇬🇧 R. Unido',
        'DE' => '🇩🇪 Alemania',   'FR' => '🇫🇷 Francia',      'IT' => '🇮🇹 Italia',
        'PT' => '🇵🇹 Portugal',   'JP' => '🇯🇵 Japón',        'KR' => '🇰🇷 Corea del Sur',
        'CN' => '🇨🇳 China',      'AU' => '🇦🇺 Australia',    'RU' => '🇷🇺 Rusia',
        'IN' => '🇮🇳 India',      'TR' => '🇹🇷 Turquía',
    ];
}

function country_flag( string $code ): string {
    $c = countries();
    if ( ! isset( $c[ $code ] ) ) return '';
    preg_match( '/^\S+/', $c[ $code ], $m );
    return $m[0] ?? '';
}

function country_kb( int $page, ?string $selected ): array {
    $all      = array_keys( countries() );
    $names    = countries();
    $per_page = 12;
    $pages    = (int) ceil( count( $all ) / $per_page );
    $slice    = array_slice( $all, $page * $per_page, $per_page );

    $rows = [];
    $row  = [];
    foreach ( $slice as $code ) {
        $label = $names[ $code ];
        if ( $code === $selected ) $label = '✅ ' . $label;
        $row[] = [ 'text' => $label, 'callback_data' => 'co:' . $code ];
        if ( count( $row ) === 3 ) { $rows[] = $row; $row = []; }
    }
    if ( $row ) $rows[] = $row;

    $nav = [];
    if ( $page > 0 )         $nav[] = [ 'text' => '◀', 'callback_data' => 'cop:' . ( $page - 1 ) ];
    $nav[] = [ 'text' => ( $page + 1 ) . '/' . $pages, 'callback_data' => 'noop' ];
    if ( $page < $pages - 1 ) $nav[] = [ 'text' => '▶', 'callback_data' => 'cop:' . ( $page + 1 ) ];
    $rows[] = $nav;
    $rows[] = [ [ 'text' => '🌍 Sin país / Omitir', 'callback_data' => 'co:' ] ];
    return $rows;
}

// ── Categorías ────────────────────────────────────────────────────

function cats_kb( array $cats, array $selected ): array {
    $rows = [];
    $row  = [];
    foreach ( $cats as $cat ) {
        $label = in_array( $cat['id'], $selected ) ? '✅ ' . $cat['name'] : $cat['name'];
        $row[] = [ 'text' => $label, 'callback_data' => 'ct:' . $cat['id'] ];
        if ( count( $row ) === 2 ) { $rows[] = $row; $row = []; }
    }
    if ( $row ) $rows[] = $row;
    $rows[] = [ [ 'text' => '✅ Listo (confirmar selección)', 'callback_data' => 'cd' ] ];
    return $rows;
}

// ── Hilos ─────────────────────────────────────────────────────────

function threads_kb( array $threads, int $page, int $total_pages ): array {
    $rows = [];
    foreach ( $threads as $t ) {
        $flag  = country_flag( $t['country'] ?? '' );
        $title = mb_substr( $t['title'], 0, 38 );
        $rows[] = [ [ 'text' => ( $flag ? $flag . ' ' : '' ) . $title . ' (' . $t['reply_count'] . '💬)', 'callback_data' => 'th:' . $t['id'] ] ];
    }
    $nav = [];
    if ( $page > 1 )           $nav[] = [ 'text' => '◀', 'callback_data' => 'tp:' . ( $page - 1 ) ];
    if ( $total_pages > 1 )    $nav[] = [ 'text' => "Pág $page/$total_pages", 'callback_data' => 'noop' ];
    if ( $page < $total_pages ) $nav[] = [ 'text' => '▶', 'callback_data' => 'tp:' . ( $page + 1 ) ];
    if ( $nav ) $rows[] = $nav;
    return $rows;
}

function show_threads( int $chat, ?int $msg_id, int $page ): void {
    $data = wp_get( "/threads?page=$page&per_page=5" );
    if ( ! $data || empty( $data['threads'] ) ) {
        $text = '📭 No hay hilos publicados aún.';
        $kb   = [];
    } else {
        $total_pages = max( 1, (int) $data['pages'] );
        $text = "📋 *Hilos del foro* — Pág $page/$total_pages\nSelecciona uno:";
        $kb   = threads_kb( $data['threads'], $page, $total_pages );
    }
    $msg_id ? edit_inline( $chat, $msg_id, $text, $kb ) : inline_msg( $chat, $text, $kb );
}

function show_thread( int $chat, ?int $msg_id, int $thread_id ): void {
    // Fetch solo metadata, sin respuestas (evita timeout en hilos grandes)
    $t = wp_get( "/threads/$thread_id?include_replies=false" );
    if ( ! $t ) {
        $err = '❌ Error cargando el hilo. Intenta de nuevo.';
        $msg_id ? edit_inline( $chat, $msg_id, $err, [] ) : msg( $chat, $err );
        return;
    }
    $flag    = country_flag( $t['country'] ?? '' );
    $country = $flag ? $flag . ' ' . $t['country'] : ( $t['country'] ?: '—' );
    $cats    = $t['categories'] ? implode( ', ', $t['categories'] ) : '—';
    $tags    = $t['tags']       ? implode( ', ', $t['tags'] )       : '—';
    $preview = mb_substr( $t['content'], 0, 600 ) . ( mb_strlen( $t['content'] ) > 600 ? '...' : '' );

    $kb = [
        [
            [ 'text' => '💬 Responder al hilo', 'callback_data' => 'rt:' . $thread_id . ':0' ],
            [ 'text' => '📋 Respuestas (' . $t['reply_count'] . ')', 'callback_data' => 'rp:' . $thread_id . ':0' ],
        ],
        [ [ 'text' => '◀ Lista de hilos', 'callback_data' => 'tl' ] ],
    ];

    if ( $msg_id ) edit_inline( $chat, $msg_id, '🔄 Cargando hilo...', [] );

    // Enviar imagen principal del hilo
    if ( ! empty( $t['image_url'] ) ) {
        $caption = $t['title'] . "\n" . $t['author'] . ' | ' . $country . ' | ' . $t['date'];
        send_photo_url( $chat, $t['image_url'], $caption );
    }

    $text = safe_text(
        "<b>" . htmlspecialchars( $t['title'] ) . "</b>\n" .
        "👤 " . htmlspecialchars( $t['author'] ) . " | $country | {$t['date']}\n" .
        "🏷️ " . htmlspecialchars( $cats ) . ( $tags !== '—' ? " | 🔖 " . htmlspecialchars( $tags ) : '' ) . "\n\n" .
        htmlspecialchars( $preview )
    );
    inline_msg( $chat, $text, $kb );
}

function show_replies( int $chat, ?int $msg_id, int $thread_id, int $page ): void {
    $t = wp_get( "/threads/$thread_id" );
    if ( ! $t ) {
        $err = '❌ Error cargando respuestas.';
        $msg_id ? edit_inline( $chat, $msg_id, $err, [] ) : msg( $chat, $err );
        return;
    }
    $replies     = $t['replies'] ?? [];
    $per_page    = 2;
    $total       = count( $replies );
    $total_pages = max( 1, (int) ceil( $total / $per_page ) );
    $page        = min( $page, $total_pages - 1 );
    $slice       = array_slice( $replies, $page * $per_page, $per_page );

    if ( $msg_id ) edit_inline( $chat, $msg_id, '🔄 Cargando respuestas...', [] );

    if ( empty( $replies ) ) {
        $text = "<b>" . htmlspecialchars( $t['title'] ) . "</b>\n\nAún no hay respuestas aprobadas.";
        $kb   = [ [ [ 'text' => '◀ Volver al hilo', 'callback_data' => 'bt:' . $thread_id ] ] ];
        inline_msg( $chat, $text, $kb );
        return;
    }

    $text   = "💬 <b>" . htmlspecialchars( $t['title'] ) . "</b>\nRespuestas — Pág " . ( $page + 1 ) . "/$total_pages\n\n";
    $global = $page * $per_page;

    // Cachear URLs de imágenes de respuestas para el callback "Ver imagen"
    // Cargamos el estado del usuario activo para guardarlo ahí
    // No podemos saber el uid aquí, así que usamos un archivo de cache compartido por thread+page
    $img_map = []; // reply_id => image_url

    foreach ( $slice as $r ) {
        $global++;
        $cite    = $r['parent_reply_id'] ? ' <i>(cita #' . $r['parent_reply_id'] . ')</i>' : '';
        $preview = mb_substr( $r['content'], 0, 200 ) . ( mb_strlen( $r['content'] ) > 200 ? '...' : '' );
        $has_img = ! empty( $r['image_url'] );
        $text   .= "<b>#$global</b> " . htmlspecialchars( $r['author'] ) . $cite . " — {$r['date']}\n" . htmlspecialchars( $preview ) . "\n\n";
        if ( $has_img ) $img_map[ $r['id'] ] = $r['image_url'];
    }

    $text = safe_text( $text );

    // Botones: Citar + Ver imagen (por respuesta)
    $kb  = [];
    $gn  = $page * $per_page;
    foreach ( $slice as $r ) {
        $gn++;
        $has_img    = ! empty( $r['image_url'] );
        $is_direct  = ( (int) $r['parent_reply_id'] === 0 ); // solo respuestas directas al hilo
        $row = [];
        if ( $is_direct ) $row[] = [ 'text' => "🗣️ Citar #$gn", 'callback_data' => 'rt:' . $thread_id . ':' . $r['id'] ];
        if ( $has_img )   $row[] = [ 'text' => '🖼️ Ver imagen', 'callback_data' => 'vi:' . $r['id'] ];
        if ( $row ) $kb[] = $row;
    }

    $nav = [];
    if ( $page > 0 )                $nav[] = [ 'text' => '◀', 'callback_data' => 'rp:' . $thread_id . ':' . ( $page - 1 ) ];
    if ( $total_pages > 1 )         $nav[] = [ 'text' => ( $page + 1 ) . '/' . $total_pages, 'callback_data' => 'noop' ];
    if ( $page < $total_pages - 1 ) $nav[] = [ 'text' => '▶', 'callback_data' => 'rp:' . $thread_id . ':' . ( $page + 1 ) ];
    if ( $nav ) $kb[] = $nav;

    $kb[] = [
        [ 'text' => '💬 Responder al hilo', 'callback_data' => 'rt:' . $thread_id . ':0' ],
        [ 'text' => '◀ Volver al hilo',     'callback_data' => 'bt:' . $thread_id ],
    ];

    inline_msg( $chat, $text, $kb );

    // Guardar el mapa de imágenes en un cache de archivo (por thread+page, no por usuario)
    if ( $img_map ) {
        $cache_file = STATE_DIR . 'imgcache_' . $thread_id . '_' . $page . '.json';
        file_put_contents( $cache_file, json_encode( $img_map ) );
    }
}

// ── Enviar a WordPress ────────────────────────────────────────────

function do_submit_thread( array $s ): array {
    $file = download_tg_file( $s['file_id'] );
    if ( ! $file ) return [ 'ok' => false, 'msg' => 'Error descargando imagen de Telegram.' ];

    $curl_file = new CURLFile( $file['path'], $s['mime'] ?? 'image/jpeg', 'image.' . $file['ext'] );
    $data      = [
        'title'   => $s['title'],
        'content' => $s['content'],
        'author'  => $s['author'],
        'country' => $s['country'] ?? '',
        'tags'    => $s['tags'] ?? '',
    ];
    if ( ! empty( $s['categories'] ) ) $data['categories'] = implode( ',', $s['categories'] );

    $res = wp_post( '/submit-thread', $data, [ 'image' => $curl_file ] );
    unlink( $file['path'] );

    if ( $res['code'] === 201 && ! empty( $res['body']['success'] ) )
        return [ 'ok' => true, 'post_id' => $res['body']['post_id'] ];
    return [ 'ok' => false, 'msg' => $res['body']['message'] ?? 'Error HTTP ' . $res['code'] ];
}

function do_submit_reply( array $s ): array {
    $data  = [
        'content'         => $s['content'],
        'author'          => $s['author'],
        'parent_reply_id' => $s['quote_id'] ?? 0,
    ];
    $files = [];
    if ( ! empty( $s['file_id'] ) ) {
        $file = download_tg_file( $s['file_id'] );
        if ( $file ) $files['image'] = new CURLFile( $file['path'], $s['mime'] ?? 'image/jpeg', 'image.' . $file['ext'] );
    }
    $res = wp_post( '/threads/' . $s['thread_id'] . '/reply', $data, $files );
    if ( isset( $file['path'] ) ) @unlink( $file['path'] );

    if ( $res['code'] === 201 && ! empty( $res['body']['success'] ) )
        return [ 'ok' => true, 'reply_id' => $res['body']['reply_id'] ];
    return [ 'ok' => false, 'msg' => $res['body']['message'] ?? 'Error HTTP ' . $res['code'] ];
}

// ── Extraer imagen del mensaje ────────────────────────────────────

function extract_image( array $message ): ?array {
    if ( ! empty( $message['photo'] ) ) {
        $l = end( $message['photo'] );
        return [ 'file_id' => $l['file_id'], 'mime' => 'image/jpeg', 'ext' => 'jpg' ];
    }
    if ( ! empty( $message['document'] ) ) {
        $d       = $message['document'];
        $allowed = [ 'image/jpeg', 'image/png', 'image/gif', 'image/webp' ];
        if ( ! in_array( $d['mime_type'], $allowed, true ) ) return null;
        $ext = explode( '/', $d['mime_type'] )[1];
        return [ 'file_id' => $d['file_id'], 'mime' => $d['mime_type'], 'ext' => ( $ext === 'jpeg' ? 'jpg' : $ext ) ];
    }
    return null;
}

// ── Resumen de respuesta ──────────────────────────────────────────

function reply_summary( int $chat, array $s ): void {
    $quote = $s['quote_id'] ? "\n<i>Citando respuesta #" . $s['quote_id'] . "</i>" : '';
    $img   = ! empty( $s['file_id'] ) ? '🖼️ Con imagen' : 'Sin imagen';
    $text  =
        "📋 <b>Tu respuesta:</b>$quote\n\n" .
        "<b>Autor:</b> " . htmlspecialchars( $s['author'] ) . "\n" .
        "<b>Imagen:</b> $img\n" .
        "<b>Contenido:</b>\n" . htmlspecialchars( mb_substr( $s['content'], 0, 300 ) ) . "\n\n¿Publicar?";
    msg( $chat, $text, [ [ '✅ Sí, publicar', '❌ Cancelar' ] ] );
}

// ── Handler: callback_query ───────────────────────────────────────

function handle_callback( int $chat, int $uid, string $data, int $msg_id, string $cb_id ): void {
    $s = load_state( $uid );

    if ( $data === 'noop' ) { answer_cb( $cb_id ); return; }

    if ( preg_match( '/^tp:(\d+)$/', $data, $m ) ) { answer_cb( $cb_id, '⏳ Cargando hilos...' ); show_threads( $chat, $msg_id, (int) $m[1] ); return; }
    if ( $data === 'tl' )                           { answer_cb( $cb_id, '⏳ Cargando hilos...' ); show_threads( $chat, $msg_id, 1 );           return; }
    if ( preg_match( '/^th:(\d+)$/', $data, $m ) ) { answer_cb( $cb_id, '⏳ Cargando hilo...' );  show_thread( $chat, $msg_id, (int) $m[1] );  return; }
    if ( preg_match( '/^bt:(\d+)$/', $data, $m ) ) { answer_cb( $cb_id, '⏳ Cargando hilo...' );  show_thread( $chat, null, (int) $m[1] );     return; }
    if ( preg_match( '/^rp:(\d+):(\d+)$/', $data, $m ) ) { answer_cb( $cb_id, '⏳ Cargando respuestas...' ); show_replies( $chat, $msg_id, (int) $m[1], (int) $m[2] ); return; }

    // Ver imagen de respuesta — busca en cache de archivos por todos los threads
    if ( preg_match( '/^vi:(\d+)$/', $data, $m ) ) {
        answer_cb( $cb_id, '🖼️ Enviando imagen...' );
        $reply_id  = (int) $m[1];
        $image_url = null;
        // Buscar en todos los archivos de cache de imagen
        foreach ( glob( STATE_DIR . 'imgcache_*.json' ) as $cache_file ) {
            $cache = json_decode( file_get_contents( $cache_file ), true ) ?? [];
            if ( isset( $cache[ $reply_id ] ) ) {
                $image_url = $cache[ $reply_id ];
                break;
            }
        }
        if ( $image_url ) {
            send_photo_url( $chat, $image_url, 'Imagen de respuesta #' . $reply_id );
        } else {
            msg( $chat, '❌ No se encontró la imagen. Recarga las respuestas.' );
        }
        // NO limpiar estado — el usuario puede seguir navegando o respondiendo
        return;
    }

    // Iniciar flujo de respuesta / cita
    if ( preg_match( '/^rt:(\d+):(\d+)$/', $data, $m ) ) {
        answer_cb( $cb_id, '✍️ Iniciando respuesta...' );
        $tid = (int) $m[1]; $qid = (int) $m[2];
        // Limpiar estado previo antes de asignar nuevo flujo
        clear_state( $uid );
        $new_state = [ 'step' => 'nr_author', 'thread_id' => $tid, 'quote_id' => $qid ];
        save_state( $uid, $new_state );
        $q = $qid ? "\n\n<i>Citando respuesta #$qid</i>" : '';
        msg( $chat, "💬 <b>Nueva respuesta</b>$q\n\n¿Nombre de autor? (o /anonimo)" );
        return;
    }

    // País: navegar página
    if ( preg_match( '/^cop:(\d+)$/', $data, $m ) ) {
        answer_cb( $cb_id );
        edit_inline( $chat, $msg_id, '🌍 Elige tu país:', country_kb( (int) $m[1], $s['country'] ?? null ) );
        return;
    }

    // País: seleccionar
    if ( preg_match( '/^co:(.*)$/', $data, $m ) ) {
        answer_cb( $cb_id, '⏳ Cargando categorías...' );
        $code           = strtoupper( $m[1] );
        $s['country']   = $code;
        $names          = countries();
        $country_label  = $code ? ( $names[ $code ] ?? $code ) : 'Sin país';

        $terms = wp_get( '/terms' );
        $cats  = $terms['categories'] ?? [];

        if ( empty( $cats ) ) {
            $s['categories'] = [];
            $s['step']       = 'nt_tags';
            save_state( $uid, $s );
            edit_inline( $chat, $msg_id, "✅ País: $country_label\n(sin categorías disponibles)", [] );
            msg( $chat, "🏷️ Escribe los *tags* (ej: anime,humor) o /saltar:" );
        } else {
            $s['cats_available'] = $cats;
            $s['categories']     = [];
            $s['step']           = 'nt_categories';
            save_state( $uid, $s );
            edit_inline( $chat, $msg_id, "✅ País: $country_label", [] );
            $r               = inline_msg( $chat, '🏷️ Elige categorías (puedes elegir varias):', cats_kb( $cats, [] ) );
            $s['cat_msg_id'] = $r['result']['message_id'] ?? 0;
            save_state( $uid, $s );
        }
        return;
    }

    // Categoría: toggle
    if ( preg_match( '/^ct:(\d+)$/', $data, $m ) ) {
        answer_cb( $cb_id );
        $id       = (int) $m[1];
        $selected = $s['categories'] ?? [];
        $selected = in_array( $id, $selected )
            ? array_values( array_filter( $selected, fn( $x ) => $x !== $id ) )
            : array_merge( $selected, [ $id ] );
        $s['categories'] = $selected;
        save_state( $uid, $s );
        edit_inline( $chat, $msg_id, '🏷️ Elige categorías:', cats_kb( $s['cats_available'] ?? [], $selected ) );
        return;
    }

    // Categorías: confirmar
    if ( $data === 'cd' ) {
        answer_cb( $cb_id );
        $selected = $s['categories'] ?? [];
        $cats     = $s['cats_available'] ?? [];
        $by_id    = array_column( $cats, 'name', 'id' );
        $names    = $selected ? implode( ', ', array_map( fn( $id ) => $by_id[ $id ] ?? '', $selected ) ) : 'Ninguna';
        $s['step'] = 'nt_tags';
        save_state( $uid, $s );
        edit_inline( $chat, $msg_id, "✅ Categorías: $names", [] );
        msg( $chat, "🏷️ Escribe los *tags* separados por comas (ej: anime,humor)\nO /saltar para omitir:" );
        return;
    }

    answer_cb( $cb_id );
}

// ── Handler: message ──────────────────────────────────────────────

function handle_message( int $chat, int $uid, array $message ): void {
    $text  = trim( $message['text'] ?? '' );
    $s     = load_state( $uid );
    $step  = $s['step'];

    // Comandos globales
    if ( $text === '/cancelar' ) { clear_state( $uid ); msg( $chat, '❌ Cancelado. /nuevo o /hilos para continuar.' ); return; }

    if ( $text === '/start' ) {
        msg( $chat,
            "👋 <b>Bot del foro AIF</b>\n\n" .
            "/nuevo — Crear un hilo\n" .
            "/hilos — Ver hilos publicados\n" .
            "/cancelar — Abortar lo que estés haciendo"
        );
        return;
    }

    if ( $text === '/nuevo' ) {
        clear_state( $uid );
        save_state( $uid, [ 'step' => 'nt_title' ] );
        msg( $chat, "📝 <b>Nuevo hilo</b>\n\nEscribe el <b>título</b>:" );
        return;
    }

    if ( $text === '/hilos' ) {
        clear_state( $uid );
        show_threads( $chat, null, 1 );
        return;
    }

    // ── Flujo: nuevo hilo ─────────────────────────────────────────

    if ( $step === 'nt_title' ) {
        if ( empty( $text ) ) { msg( $chat, 'El título no puede estar vacío:' ); return; }
        $s['title'] = $text; $s['step'] = 'nt_content';
        save_state( $uid, $s );
        msg( $chat, '✍️ Escribe el <b>contenido</b> del hilo:' );
        return;
    }

    if ( $step === 'nt_content' ) {
        if ( empty( $text ) ) { msg( $chat, 'El contenido no puede estar vacío:' ); return; }
        $s['content'] = $text; $s['step'] = 'nt_author';
        save_state( $uid, $s );
        msg( $chat, '👤 ¿Nombre de autor? (o /anonimo)' );
        return;
    }

    if ( $step === 'nt_author' ) {
        $s['author'] = ( $text === '/anonimo' || empty( $text ) ) ? 'Anónimo' : $text;
        $s['step']   = 'nt_country';
        save_state( $uid, $s );
        $r               = inline_msg( $chat, '🌍 Elige tu país:', country_kb( 0, null ) );
        $s['co_msg_id']  = $r['result']['message_id'] ?? 0;
        save_state( $uid, $s );
        return;
    }

    // nt_country y nt_categories → manejados por callbacks
    // Si el usuario escribe texto en esos pasos, ignorar (la selección es por botón)
    if ( $step === 'nt_country' || $step === 'nt_categories' ) {
        msg( $chat, 'Por favor usa los botones de arriba para seleccionar.' );
        return;
    }

    if ( $step === 'nt_tags' ) {
        $s['tags'] = ( $text === '/saltar' || empty( $text ) ) ? '' : $text;
        $s['step'] = 'nt_image';
        save_state( $uid, $s );
        msg( $chat, '🖼️ Envía la *imagen* del hilo (JPG, PNG, GIF, WebP) — obligatoria:' );
        return;
    }

    if ( $step === 'nt_image' ) {
        $fi = extract_image( $message );
        if ( ! $fi ) { msg( $chat, '❌ Solo imágenes (JPG, PNG, GIF, WebP). Inténtalo de nuevo:' ); return; }
        $s = array_merge( $s, $fi );
        $s['step'] = 'nt_confirm';
        save_state( $uid, $s );

        $cats      = $s['cats_available'] ?? [];
        $sel_ids   = $s['categories'] ?? [];
        $by_id     = array_column( $cats, 'name', 'id' );
        $cats_text = $sel_ids ? implode( ', ', array_map( fn( $id ) => $by_id[ $id ] ?? '', $sel_ids ) ) : 'Ninguna';
        $cn        = countries();
        $co_label  = $s['country'] ? ( $cn[ $s['country'] ] ?? $s['country'] ) : 'Sin país';

        $summary =
            "📋 <b>Resumen del hilo:</b>\n\n" .
            "<b>Título:</b> " . htmlspecialchars( $s['title'] ) . "\n" .
            "<b>Autor:</b> " . htmlspecialchars( $s['author'] ) . "\n" .
            "<b>País:</b> $co_label\n" .
            "<b>Categorías:</b> " . htmlspecialchars( $cats_text ) . "\n" .
            "<b>Tags:</b> " . htmlspecialchars( $s['tags'] ?: 'Ninguno' ) . "\n" .
            "<b>Contenido:</b>\n" . htmlspecialchars( mb_substr( $s['content'], 0, 300 ) ) . ( mb_strlen( $s['content'] ) > 300 ? '...' : '' ) . "\n\n" .
            "¿Publicar?";
        msg( $chat, $summary, [ [ '✅ Sí, publicar', '❌ Cancelar' ] ] );
        return;
    }

    if ( $step === 'nt_confirm' ) {
        if ( strpos( $text, '❌' ) !== false ) { clear_state( $uid ); msg( $chat, '❌ Cancelado.' ); return; }
        if ( strpos( $text, '✅' ) === false ) { msg( $chat, 'Usa los botones.', [ [ '✅ Sí, publicar', '❌ Cancelar' ] ] ); return; }
        msg( $chat, '⏳ Enviando al foro...' );
        $r = do_submit_thread( $s );
        msg( $chat, $r['ok'] ? "✅ Hilo enviado. Pendiente de moderación.\nID: `{$r['post_id']}`" : "❌ Error: {$r['msg']}" );
        clear_state( $uid );
        return;
    }

    // ── Flujo: nueva respuesta ────────────────────────────────────

    if ( $step === 'nr_author' ) {
        $s['author'] = ( $text === '/anonimo' || empty( $text ) ) ? 'Anónimo' : $text;
        $s['step']   = 'nr_content';
        save_state( $uid, $s );
        msg( $chat, '✍️ Escribe el <b>contenido</b> de tu respuesta:' );
        return;
    }

    if ( $step === 'nr_content' ) {
        if ( empty( $text ) ) { msg( $chat, 'El contenido no puede estar vacío:' ); return; }
        $s['content'] = $text; $s['step'] = 'nr_image';
        save_state( $uid, $s );
        msg( $chat, '🖼️ Envía una imagen (opcional) o /saltar:' );
        return;
    }

    if ( $step === 'nr_image' ) {
        if ( $text === '/saltar' ) {
            $s['file_id'] = null; $s['step'] = 'nr_confirm';
            save_state( $uid, $s );
            reply_summary( $chat, $s );
            return;
        }
        $fi = extract_image( $message );
        if ( ! $fi ) { msg( $chat, '❌ Imagen no válida. Envía una imagen o /saltar:' ); return; }
        $s = array_merge( $s, $fi );
        $s['step'] = 'nr_confirm';
        save_state( $uid, $s );
        reply_summary( $chat, $s );
        return;
    }

    if ( $step === 'nr_confirm' ) {
        if ( strpos( $text, '❌' ) !== false ) { clear_state( $uid ); msg( $chat, '❌ Cancelado.' ); return; }
        if ( strpos( $text, '✅' ) === false ) { msg( $chat, 'Usa los botones.', [ [ '✅ Sí, publicar', '❌ Cancelar' ] ] ); return; }
        msg( $chat, '⏳ Enviando respuesta...' );
        $r = do_submit_reply( $s );
        msg( $chat, $r['ok'] ? "✅ Respuesta enviada. Pendiente de moderación.\nID: `{$r['reply_id']}`" : "❌ Error: {$r['msg']}" );
        clear_state( $uid );
        return;
    }

    // Idle
    msg( $chat, "/nuevo — Crear hilo\n/hilos — Ver hilos\n/cancelar — Abortar" );
}

// ── Bootstrap ─────────────────────────────────────────────────────

$update   = json_decode( file_get_contents( 'php://input' ), true );
if ( ! $update ) { http_response_code( 200 ); exit; }

$callback = $update['callback_query'] ?? null;
$message  = $update['message']        ?? null;

if ( $callback ) {
    $chat = $callback['message']['chat']['id'];
    $uid  = $callback['from']['id'];
    if ( ! in_array( $uid, ALLOWED_USERS, true ) ) { answer_cb( $callback['id'] ); http_response_code( 200 ); exit; }
    handle_callback( $chat, $uid, $callback['data'], $callback['message']['message_id'], $callback['id'] );
} elseif ( $message ) {
    $chat = $message['chat']['id'];
    $uid  = $message['from']['id'];
    if ( ! in_array( $uid, ALLOWED_USERS, true ) ) { msg( $chat, '⛔ Sin permiso.' ); http_response_code( 200 ); exit; }
    handle_message( $chat, $uid, $message );
}

http_response_code( 200 );