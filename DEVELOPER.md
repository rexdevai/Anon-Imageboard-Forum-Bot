# AIF Telegram Bot — Technical Documentation

**Author:** Rexdevai  
**Stack:** PHP 7.4+ · Telegram Bot API · WordPress REST API (multipart/form-data)

---

## Architecture

Single-file webhook handler (`webhook.php`). No framework, no Composer. State is persisted to disk as JSON files. All outbound calls go to either the Telegram Bot API or the plugin's REST API.

```
Telegram server
    │
    │  POST /webhook.php  (incoming update)
    ▼
webhook.php
    ├── Bootstrap: decode JSON from php://input
    ├── Route: callback_query → handle_callback()
    │           message       → handle_message()
    ├── Auth: ALLOWED_USERS check
    ├── State: load_state(uid) → process → save_state(uid)
    └── API calls:
           tg()  → Telegram Bot API
           api() → WordPress REST API (AIF plugin)
```

---

## Files

```
bot/
├── webhook.php           All bot logic (one file)
├── config.php            Runtime credentials (excluded from Git)
├── config.example.php    Safe template (committed to Git)
├── estados/              Conversation state — one JSON file per Telegram user ID
│   └── .htaccess         deny from all
└── .gitignore
```

---

## Configuration constants (config.php)

| Constant | Description |
|----------|-------------|
| `BOT_TOKEN` | Telegram bot token from @BotFather |
| `WP_URL` | WordPress site URL (no trailing slash) |
| `AIF_API_KEY` | Must match `AIF_BOT_API_KEY` in `wp-config.php` |
| `ALLOWED_USERS` | Array of Telegram user IDs allowed to use the bot |
| `STATE_DIR` | Path to conversation state directory |

---

## State machine

Each user has an independent state stored in `estados/{uid}.json`.

### State schema

```json
{
  "step": "idle | title | content | author | country | categories | tags | image | confirm | nr_content | nr_author | nr_image | nr_confirm | view_thread | view_replies",
  "title": "...",
  "content": "...",
  "author": "...",
  "country": "VE",
  "categories": [1, 2],
  "tags": "anime, moe",
  "image_file_id": "...",
  "thread_id": 123,
  "reply_page": 0,
  "total_reply_pages": 3,
  "parent_reply_id": 0,
  "parent_reply_preview": "...",
  "threads": [ {...} ],
  "thread_msg_id": 456,
  "page": 0,
  "total_pages": 5,
  "cats_msg_id": 789,
  "available_cats": [ {"id": 1, "name": "General"} ],
  "selected_cats": [1]
}
```

### Step flow — /nuevo

```
idle → title → content → author → country → categories → tags → image → confirm
                                                                           │
                                                              ✅ → do_submit_thread()
                                                              ❌ → idle
```

### Step flow — /hilos

```
idle → view_thread (list)
         │
         → [tap thread] → view_thread (detail)
              │
              ├── [Responder] → nr_content → nr_author → nr_image → nr_confirm
              │                                                         │
              │                                             ✅ → do_submit_reply()
              │                                             ❌ → idle
              │
              └── [Ver respuestas] → view_replies
                       │
                       ├── [Citar respuesta] → sets parent_reply_id + preview → nr_content → ...
                       └── [Siguiente/Anterior] → paginate replies
```

---

## Core functions

### State management

```php
state_file(int $uid): string     // path: STATE_DIR/{uid}.json
load_state(int $uid): array      // reads JSON or returns ['step'=>'idle']
save_state(int $uid, array $s)   // writes JSON
clear_state(int $uid)            // deletes file
```

### Telegram API wrappers

```php
tg(string $method, array $params): ?array
    // POST to https://api.telegram.org/bot{BOT_TOKEN}/{method}
    // Returns decoded JSON response or null

msg(int $chat, string $text, array $reply_kb = []): ?array
    // sendMessage with HTML parse_mode
    // reply_kb: [[['Button 1', 'Button 2']]] → reply keyboard
    // empty reply_kb → removes keyboard

inline_msg(int $chat, string $text, array $kb): ?array
    // sendMessage with inline_keyboard

edit_inline(int $chat, int $msg_id, string $text, array $kb): void
    // editMessageText with inline_keyboard

answer_cb(string $cb_id, string $text = ''): void
    // answerCallbackQuery — must call to dismiss the loading spinner
```

### WordPress REST API calls

```php
api(string $method, string $endpoint, array $data = [], array $files = []): array
    // method: GET | POST
    // endpoint: e.g. '/wp-json/aif/v1/threads'
    // files: ['image' => '/tmp/file.jpg'] — multipart upload
    // Returns: ['ok' => bool, 'data' => array, 'status' => int]
```

All API calls include `X-AIF-API-Key: {AIF_API_KEY}` header.

### Submission helpers

```php
do_submit_thread(array $s): array
    // Downloads image from Telegram, POSTs multipart to /wp-json/aif/v1/submit-thread
    // Returns: ['ok' => bool, 'post_id' => int]

do_submit_reply(array $s): array
    // Downloads image from Telegram (if any), POSTs to /wp-json/aif/v1/threads/{id}/reply
    // Returns: ['ok' => bool, 'reply_id' => int, 'msg' => string]
```

### Display helpers

```php
reply_summary(int $chat, array $s): void
    // Renders confirmation summary before submitting a thread
    // Shows: title, content preview, author, country, categories, tags, image status

format_thread_detail(array $thread, array $cats, array $s): [string, array]
    // Returns [message_text, inline_keyboard] for a thread detail view

format_replies_page(array $replies, int $page, int $total_pages, array $thread): [string, array]
    // Returns paginated reply view with quote buttons
```

---

## Image handling

Telegram sends photos as a `photo` array (multiple sizes) — the bot always picks the last element (largest). For documents, it uses the `document.file_id`.

Download flow:
1. `tg('getFile', ['file_id' => ...])` → get file path
2. `https://api.telegram.org/file/bot{TOKEN}/{file_path}` → download to temp file
3. POST the temp file to WordPress REST API as `image` field (multipart)
4. Delete temp file

The `imgcache_*.json` files in `estados/` are intermediate state snapshots created during image upload steps. They're safe to delete but are cleaned up automatically when state is cleared.

---

## Callback query routing

Inline keyboard buttons carry `callback_data` strings. The handler in `handle_callback()` dispatches on patterns:

| Pattern | Action |
|---------|--------|
| `thread:{id}` | View thread detail (replaces list message) |
| `page:{n}` | Navigate thread list page |
| `reply_page:{n}` | Navigate replies page |
| `quote:{reply_id}` | Start reply flow with parent_reply_id set |
| `cat:{id}` | Toggle category selection during /nuevo |
| `cats_done` | Confirm category selection |
| `reply:{thread_id}` | Start reply-to-thread flow |
| `view_replies:{thread_id}` | View thread replies |

---

## Pagination

**Thread list:** Stored in state as `threads[]` (all threads from one API call, page=1). Navigation slices the array locally (5 per page) to avoid repeated API calls.

**Replies:** Stored in state as full reply list. Navigation slices locally (5 per page).

---

## Webhook setup

Register once via HTTP GET:
```
https://api.telegram.org/bot{BOT_TOKEN}/setWebhook?url=https://your-site.com/path/webhook.php
```

Verify:
```
https://api.telegram.org/bot{BOT_TOKEN}/getWebhookInfo
```

The server must respond with HTTP 200. The bot always ends with `http_response_code(200)` even on errors, to prevent Telegram from retrying.

---

## Error handling

- API errors from WordPress are surfaced to the user as text messages
- Network errors (curl) return `['ok' => false, 'data' => [], 'status' => 0]`
- State corruption (malformed JSON) resets to `['step' => 'idle']`
- Unknown callback data is silently answered (callback spinner dismissed) and ignored

---

## Integration with Anon Imageboard Forum plugin

| Bot action | Plugin endpoint | Auth |
|------------|-----------------|------|
| Fetch categories/tags for wizard | `GET /wp-json/aif/v1/terms` | Public |
| List threads for /hilos | `GET /wp-json/aif/v1/threads?page=1` | Public |
| Read thread detail | `GET /wp-json/aif/v1/threads/{id}?include_replies=true` | Public |
| Submit new thread | `POST /wp-json/aif/v1/submit-thread` | `X-AIF-API-Key` |
| Submit reply | `POST /wp-json/aif/v1/threads/{id}/reply` | `X-AIF-API-Key` |

Bot posts are tagged with `_aif_author_ip = 'telegram-bot'` by the plugin for moderation identification.

---

## Security

- `ALLOWED_USERS` check runs before any state is loaded or modified
- Unauthorized requests get a silent `answer_cb()` (callbacks) or `'⛔ Sin permiso.'` (messages)
- `config.php` is excluded from Git via `.gitignore`
- `estados/` has `.htaccess` blocking web access (deny from all)
- Temp image files are deleted after upload regardless of success/failure
