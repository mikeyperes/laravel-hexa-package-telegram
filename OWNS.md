# What this package owns

Telegram bot notifications and commands.

- `api.telegram.org`: the outside service's own address; only this package sends requests to it.

## How to call it

- Call `hexa_package_telegram\Services\TelegramService`
- Call `hexa_package_telegram\Domains\Push\TelegramPushService`
- Call `hexa_package_telegram\Domains\Bot\TelegramBotClient`
