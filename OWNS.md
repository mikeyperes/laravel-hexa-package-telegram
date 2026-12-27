# What this package owns

Telegram bot notifications and commands.

- `api.telegram.org`: the outside service's own address; only this package sends requests to it.
- `telegram_bot_registry`: the setting with the saved bots.

## How to call it

- Call `hexa_package_telegram\Contracts\TelegramPushContract`: sends text or a message with buttons to a chat or a person.
- Call `hexa_package_telegram\Services\TelegramService`: the older entry point, for the active bot.
- Call `hexa_package_telegram\Domains\Bot\TelegramBotClient`: the requests to Telegram, for a named bot.
- Call `hexa_package_telegram\Domains\TwoFactor\TelegramSignInChannel`: how Hexa Core brings sign-in codes, through Core's `SignInCodeChannels`.
- Call `hexa_package_telegram\Contracts\TelegramInboundHandlerContract`: implement it to take incoming messages.
