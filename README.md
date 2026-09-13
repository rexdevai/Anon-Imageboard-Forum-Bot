# AIF Telegram Bot

> Telegram bot for [Anon Imageboard Forum](https://github.com/rexdevai/anon-imageboard-forum-public) — allows creating threads and replies on a WordPress imageboard directly from Telegram, without a browser or login.

**Author:** Revdevai  
**Companion plugin:** Anon Imageboard Forum v1.0.0+  
**Stack:** PHP · Telegram Bot API · WordPress REST API  
**License:** Private / All rights reserved

---

## What it does

This bot acts as an alternative front-end for the imageboard. Authorized users can:

- Create a new thread via a guided step-by-step wizard
- Browse existing threads (paginated)
- Read a thread's replies inline in Telegram
- Reply to a thread or quote a specific reply
- Do all of this without opening a browser

All submissions go through the plugin's REST API and enter as **pending** — the same moderation flow as web submissions. Nothing is published without admin approval.

---

## How it works

The bot uses a **webhook** setup: Telegram sends incoming updates to a PHP file hosted on your server (`webhook.php`). Each message is processed and a response is sent back via the Telegram Bot API.

Conversation state is stored in JSON files on disk (one per Telegram user ID), so multi-step flows survive between messages.

### Commands

| Command | Description |
|---------|-------------|
| `/nuevo` | Start the thread creation wizard |
| `/hilos` | Browse existing published threads |
| `/cancelar` | Abort the current wizard at any step |

### Thread creation wizard (`/nuevo`)

```
/nuevo
  → Enter title
  → Enter content
  → Enter author name (or skip for "Anónimo")
  → Select country (shown as flag buttons)
  → Select categories (from the forum's categories)
  → Enter tags (comma-separated, or skip)
  → Upload image (required)
  → Confirm summary → Submit
```

### Thread browser (`/hilos`)

```
/hilos
  → Paginated thread list (inline keyboard)
  → Select thread → View thread details
     → [Reply to thread] → content → image (optional) → confirm
     → [View replies] → paginated replies
        → [Quote reply] → reply content → confirm
        → [Next/Prev page]
```

---

## Setup

### 1. Create the bot

1. Open Telegram and message [@BotFather](https://t.me/BotFather)
2. Send `/newbot`, follow the prompts
3. Copy the token BotFather gives you

### 2. Configure the plugin

In `wp-config.php` of your WordPress site, add:
```php
define( 'AIF_BOT_API_KEY', 'your-long-random-secret-key' );
```

### 3. Configure the bot

Copy `config.example.php` to `config.php` and fill in:
```php
define( 'BOT_TOKEN',      'your-telegram-bot-token' );
define( 'WP_URL',         'https://your-wordpress-site.com' );
define( 'AIF_API_KEY',    'your-long-random-secret-key' );  // same as AIF_BOT_API_KEY
define( 'ALLOWED_USERS',  [ 123456789 ] );  // your Telegram numeric ID
```

To find your Telegram ID: message [@userinfobot](https://t.me/userinfobot)

### 4. Upload and register the webhook

Upload the `bot/` folder to your server (outside the WordPress public folder is fine, or in a subdirectory).

Register the webhook with Telegram (run once):
```
https://api.telegram.org/bot<BOT_TOKEN>/setWebhook?url=https://your-site.com/path-to-bot/webhook.php
```

### 5. Verify

Send `/start` to your bot in Telegram. If configured correctly, it will reply with the available commands.

---

## File structure

```
bot/
├── webhook.php           Main bot logic — handles all incoming updates
├── config.php            Your credentials (never commit this)
├── config.example.php    Safe template to commit to the repository
├── estados/              Conversation state files (one JSON per user ID)
│   └── .htaccess         Blocks direct web access to state files
└── .gitignore            Excludes config.php and estados/ from Git
```

---

## Security

- Only Telegram user IDs listed in `ALLOWED_USERS` can interact with the bot
- All API calls to WordPress use the `X-AIF-API-Key` header
- The API key is never hardcoded — it lives in `config.php` which is excluded from Git
- State files are stored in `estados/` with an `.htaccess` blocking web access
- All content submitted through the bot enters as `pending` and requires admin moderation

**Never commit `config.php` to any repository.** Use `config.example.php` as the template.

---

## Requirements

- PHP 7.4+ with `curl` extension enabled
- A publicly accessible HTTPS URL for the webhook endpoint
- WordPress site with Anon Imageboard Forum plugin installed and `AIF_BOT_API_KEY` defined
- A Telegram bot token from @BotFather

---

## Créditos

Developed by **Rexdevai**. Built using the Telegram Bot API and WordPress REST API, with AI-assisted development. All product decisions and feature design were defined by the author.

---

*[ES] Versión en español disponible en [README.es.md](./README.es.md)*
