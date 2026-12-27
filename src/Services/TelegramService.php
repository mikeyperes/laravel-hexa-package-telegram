<?php

namespace hexa_package_telegram\Services;

use hexa_package_telegram\Contracts\TelegramPushContract;
use hexa_package_telegram\Domains\Bot\TelegramBotClient;

/** The older entry point for the active bot. It delivers what it is given; what a message says belongs to the app that sends it. */
class TelegramService
{
    public function __construct(
        protected TelegramBotClient $botClient,
        protected TelegramPushContract $push,
    ) {}

    public function testBotToken(?string $token = null): array
    {
        return $this->botClient->testBotToken($token)->toArray();
    }

    public function setWebhook(string $url): array
    {
        return $this->botClient->setWebhook($url)->toArray();
    }

    public function getWebhookInfo(): array
    {
        return $this->botClient->getWebhookInfo();
    }

    public function sendMessage(string $message, ?string $chatId = null): array
    {
        return $this->push->sendText($message, $chatId)->toArray();
    }

    public function sendMessageWithButtons(string $message, array $buttons, ?string $chatId = null): array
    {
        return $this->push->sendRichMessage($message, $buttons, $chatId)->toArray();
    }
}
