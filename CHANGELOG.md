# Changelog

## 4.2.0 - 2026-12-27
- Removed: `TelegramService::sendArticleApproval()` and `notifyPublished()`, two messages about Publish's articles. Publish words them itself since its version 18.63.10, and nothing else called them. This package only delivers.

## 4.1.2 - 2026-12-27
- Changed: `composer.json` declares Hexa Core `^11.4.224`, the lowest version that holds everything this package calls. It was used without being declared.

## 4.1.1 - 2026-11-28
- Changed: Send Telegram Bot API requests through Hexa Core’s guarded outbound client.

## 4.1.0 - 2026-10-03
- Added: This changelog starts here; earlier history is in Git.
