<?php

namespace hexa_package_telegram\Domains\TwoFactor;

use hexa_core\Models\User;
use hexa_core\TwoFactor\Contracts\SignInCodeChannel;
use hexa_package_telegram\Contracts\TelegramPushContract;
use hexa_package_telegram\Domains\Config\TelegramConfigRepository;
use hexa_package_telegram\Domains\DeliveryLogs\TelegramDeliveryLogger;
use Illuminate\Support\Str;

/** Brings Hexa Core's sign-in codes to a person's Telegram, through the active bot. Core makes and checks the codes. */
final class TelegramSignInChannel implements SignInCodeChannel
{
    /** Uses the saved bots, the one way to send, and the delivery log. */
    public function __construct(
        private readonly TelegramConfigRepository $config,
        private readonly TelegramPushContract $push,
        private readonly TelegramDeliveryLogger $logger,
    ) {}

    /** The name saved with the person; it never changes. */
    public function key(): string
    {
        return 'telegram';
    }

    /** The page where the bot is set up. */
    public function settingsRoute(): string
    {
        return 'settings.telegram';
    }

    /** Whether the active bot has a token and a name. */
    public function isReady(): bool
    {
        return $this->config->isConfigured();
    }

    /** The active bot's name. */
    public function accountName(): string
    {
        return $this->config->getBotUsername();
    }

    /** Gives a link that opens the bot and works for ten minutes. */
    public function beginLink(User $user): array
    {
        if (!$this->isReady()) {
            return [
                'success' => false,
                'error'   => 'Telegram bot is not configured. Set it up in Settings > Telegram.',
            ];
        }

        $linkToken = Str::random(32);
        cache()->put('telegram_link:' . $linkToken, $user->getKey(), now()->addMinutes(10));

        return [
            'success'  => true,
            'bot_link' => 'https://t.me/' . $this->accountName() . '?start=' . $linkToken,
            'token'    => $linkToken,
        ];
    }

    /** Whether the person's Telegram is known. */
    public function isLinked(User $user): bool
    {
        return trim((string) $user->telegram_chat_id) !== '';
    }

    /** Sends the code as a message from the bot. */
    public function sendCode(User $user, string $code): bool
    {
        return $this->isLinked($user) && $this->push->sendTextToChatId(
            (string) $user->telegram_chat_id,
            'Your ' . config('hws.app_name', 'HWS') . ' 2FA code: ' . $code . "\n\nThis code expires in 10 minutes."
        )->success;
    }

    /** Takes what a person writes to the bot: links their account, or says where codes belong. */
    public function handleWebhook(array $payload): void
    {
        $message = $payload['message'] ?? null;
        if (!is_array($message) || !isset($message['text'])) {
            return;
        }

        $chatId = isset($message['chat']['id']) ? (string) $message['chat']['id'] : '';
        $text = trim((string) ($message['text'] ?? ''));
        $username = (string) ($message['from']['username'] ?? ($message['from']['first_name'] ?? 'Unknown'));

        if ($chatId === '') {
            return;
        }

        if (str_starts_with($text, '/start ')) {
            $this->handleStartLink($chatId, $username, trim(substr($text, 7)));
            return;
        }

        if (preg_match('/^\d{6}$/', $text)) {
            $this->push->sendTextToChatId(
                $chatId,
                'Enter verification codes in the browser challenge screen. Telegram delivers codes, but it does not verify replies here.'
            );
            return;
        }

        $this->logger->logWebhook('ignored_message', [
            'chat_id' => $chatId,
            'text'    => $text,
        ]);
    }

    /** Links the person who opened the bot with the link they were given; the link works once. */
    private function handleStartLink(string $chatId, string $username, string $linkToken): void
    {
        $userId = cache()->pull('telegram_link:' . $linkToken);
        if (!$userId) {
            $this->push->sendTextToChatId(
                $chatId,
                'Invalid or expired link token. Start the Telegram setup again from ' . config('hws.app_name', 'the system') . '.'
            );
            return;
        }

        $user = User::find($userId);
        if (!$user) {
            $this->push->sendTextToChatId($chatId, 'The linked user account could not be found.');
            return;
        }

        $user->update([
            'telegram_chat_id' => $chatId,
            'telegram_username'=> $username,
        ]);

        $this->logger->logWebhook('linked_user', [
            'user_id'  => $user->getKey(),
            'chat_id'  => $chatId,
            'username' => $username,
        ]);

        $this->push->sendTextToChatId(
            $chatId,
            'Linked successfully to ' . $user->email . '. Return to the browser to finish enabling Telegram 2FA.'
        );
    }
}
