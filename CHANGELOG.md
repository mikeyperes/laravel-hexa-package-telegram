# Changelog

## 4.3.1 - 2026-12-27
- Removed: `TelegramTwoFactorTransportContract` and `TelegramTwoFactorTransport`, which nothing uses since 4.3.0. Update Hexa Core to 11.15.1 first: an older one still looks for the first of them, and every page would fail.

## 4.3.0 - 2026-12-27
- Added: The package signs up with Hexa Core as the way sign-in codes reach Telegram (`TelegramSignInChannel`, Core's `SignInCodeChannels`). Links, codes and messages are the same as before. Needs Hexa Core 11.15.1 or newer.
- Changed: `config/telegram.php` holds `bot_token` and `bot_username`. The package reads its environment values itself; before, it read them from Hexa Core's settings file.
- Deprecated: `TelegramTwoFactorTransportContract` and `TelegramTwoFactorTransport`. Nothing uses them any more; the next version removes them.

## 4.2.0 - 2026-12-27
- Removed: `TelegramService::sendArticleApproval()` and `notifyPublished()`, two messages about Publish's articles. Publish words them itself since its version 18.63.10, and nothing else called them. This package only delivers.

## 4.1.2 - 2026-12-27
- Changed: `composer.json` declares Hexa Core `^11.4.224`, the lowest version that holds everything this package calls. It was used without being declared.

## 4.1.1 - 2026-11-28
- Changed: Send Telegram Bot API requests through Hexa Core’s guarded outbound client.

## 4.1.0 - 2026-10-03
- Added: This changelog starts here; earlier history is in Git.
