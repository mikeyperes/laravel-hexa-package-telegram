# laravel-hexa-package-telegram

Sends messages through one or more Telegram bots, receives what people write to them, and carries the sign-in codes of Hexa Core's two-factor check. What a message means belongs to the app or package that listens.

## Identity

- Kind: Laravel package, a connector to one outside service
- Package slug: `telegram`
- Composer name: `hexawebsystems/laravel-hexa-package-telegram`
- PHP namespace: `hexa_package_telegram`
- Version: `4.3.0`
- Installed on: Billing, Code, Publish

## Required packages and tools

- PHP `^8.2`.
- `hexawebsystems/laravel-hexa-core` `^11.15.1`: the sign-up for sign-in codes, guarded web requests (`SafeOutboundHttpClient`), encrypted credentials, settings, people, sign-in checks, page scripts, documentation page and the package list.

## Features

### Sending

`TelegramPushContract` sends text or a message with buttons to a chat, a person or several people; a person needs a linked Telegram chat. Every call gives a `TelegramDeliveryResult` with `success`, `message` and `data`. Main file: `src/Domains/Push/TelegramPushService.php`.

`TelegramService` is the older entry point with the same work for the active bot. Main file: `src/Services/TelegramService.php`.

### Several bots

Each bot has a key, a name, its token and a default chat; one is active. A call uses the active one unless it names another. Main file: `src/Domains/Config/TelegramConfigRepository.php`.

### Incoming messages

Telegram sends updates to the addresses below. Each is checked by a secret first, then offered to the registered handlers in order until one takes it. Only the address of a bot of its own proves which bot a message came from. The last chats that wrote to a bot are remembered, so one can be chosen as its default. Main file: `src/Domains/Webhooks/TelegramInboundRouter.php`.

### Two-factor sign-in

The package signs up with Core's `SignInCodeChannels`. It links a person's Telegram to their account and sends the codes Core makes; Core checks them and decides when the method is on. Main file: `src/Domains/TwoFactor/TelegramSignInChannel.php`.

## How it is used

These need a signed-in user whose role allows that route name (`web`, `auth`, `locked`, `system_lock`, `two_factor`, `role`):

| Route | Name | What it does |
| --- | --- | --- |
| `GET /raw-telegram` | `telegram.index` | A page to try the package |
| `GET /settings/telegram` | `settings.telegram` | The settings page |
| `POST /settings/telegram` | `settings.telegram.update` | Saves a bot |
| `POST /settings/telegram/bots/{botKey}/activate` | `settings.telegram.bots.activate` | Makes a bot the active one |
| `POST /settings/telegram/bots/{botKey}/test` | `settings.telegram.bots.test` | Tests one bot |
| `POST /settings/telegram/bots/{botKey}/webhook` | `settings.telegram.bots.webhook` | Points Telegram at this app for one bot |
| `GET /settings/telegram/bots/{botKey}/webhook-info` | `settings.telegram.bots.webhook-info` | What Telegram has for one bot |
| `POST /settings/telegram/test` | `settings.telegram.test` | Tests the active bot |
| `POST /settings/telegram/webhook` | `settings.telegram.webhook` | Points Telegram at this app for the active bot |
| `GET /settings/telegram/webhook-info` | `settings.telegram.webhook-info` | What Telegram has for the active bot |
| `POST /telegram/send` | `telegram.send` | Sends a test message |
| `POST /telegram/set-webhook` | `telegram.set-webhook` | Sets the active bot's address by hand |
| `POST /telegram/webhook-info` | `telegram.webhook-info` | What Telegram has for the active bot |

These run through `throttle:telegram-webhook`, with no sign-in:

| Route | Name | What it does |
| --- | --- | --- |
| `POST /telegram/webhook` | `telegram.webhook` | Receives updates of the active bot. Checks Telegram's secret header first |
| `POST /telegram/webhook/{botKey}` | `telegram.webhook.account` | Receives updates of one named bot. Checks that bot's own secret first |

The package has no commands.

To set it up:

1. Make a bot with BotFather, https://t.me/BotFather.
2. Save its token and user name on `/settings/telegram`.
3. Set the webhook there, and allow Telegram as a two-factor method in Core's settings.

## Settings

Changed on the settings page:

- A bot's token: stored encrypted by Core's credential store as `telegram`.
- `telegram_bot_registry`: the bots, without their tokens. `telegram_active_bot_key`: the active one.
- `telegram_default_chat_id`, `telegram_bot_username`: the first bot's default chat and name.

Kept by the package itself: `telegram_recent_chats`.

Read, and set elsewhere or earlier: `2fa_method_telegram` (Core's switch for two-factor by Telegram), and the older `telegram_bot_token`, `telegram_chat_id`, `2fa_telegram_bot_token` and `2fa_telegram_bot_username`.

`config/telegram.php` holds `version` and:

- `bot_token` (`TELEGRAM_BOT_TOKEN`) and `bot_username` (`TELEGRAM_BOT_USERNAME`): the first bot, used only when nothing is saved on the settings page.
- `inbound_handlers`: the classes that take incoming messages.
- `webhook_secret_token` (`HWS_TELEGRAM_WEBHOOK_SECRET_TOKEN`): the secret of incoming updates; when empty, one is made from the app's key.
- `webhook_max_payload_bytes` (`HWS_TELEGRAM_WEBHOOK_MAX_PAYLOAD_BYTES`, 1 MB) and `webhook_throttle_per_minute` (`HWS_TELEGRAM_WEBHOOK_THROTTLE_PER_MINUTE`, 120, at most 600).

## Stored data

No tables. Core keeps the settings and credentials, and a person's Telegram chat.

## Extension points

A class that implements `TelegramInboundHandlerContract` (`supports`, `handle`), named under `inbound_handlers`, takes incoming messages. Chatbox does this.

## What it calls

- `api.telegram.org`.
- Hexa Core: `SafeOutboundHttpClient`, `CredentialService`, `Setting`, `User`, `GenericService`, `PackageAssetRegistry`, `PackageRegistryService` and `DocumentationService`.

## Code layout

- `src/Domains/Bot`: the requests to Telegram.
- `src/Domains/Config`: the bots.
- `src/Domains/Push`, `src/Domains/Recipients`: sending, and a person's chat.
- `src/Domains/Webhooks`: incoming messages.
- `src/Domains/TwoFactor`: sign-in codes.
- `src/Domains/DeliveryLogs`: what was sent.
- `src/Contracts`, `src/DTOs`: what other code uses, and the result.
- `src/Http/Controllers`: the pages and the incoming addresses.
- `BUGLOG.md`: the bug log.

## Tests

Covered: linking and signing in with a code through Core's pages, refused and accepted updates, their size and limit, each bot's own secret, and the pages' scripts. No live request.

Run from the application root: `php scripts/test-packages.php --package=laravel-hexa-package-telegram`
