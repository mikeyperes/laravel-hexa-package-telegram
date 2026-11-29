<?php

namespace hexa_package_telegram\Domains\Bot;

use hexa_package_telegram\Domains\Config\TelegramConfigRepository;
use hexa_package_telegram\DTOs\TelegramDeliveryResult;
use GuzzleHttp\Utils;
use hexa_core\Security\Http\OutboundHttpResponse;
use hexa_core\Security\Http\SafeOutboundHttpClient;

class TelegramBotClient
{
    public function __construct(protected TelegramConfigRepository $config) {}

    public function testBotToken(?string $token = null, ?string $botKey = null): TelegramDeliveryResult
    {
        $botToken = $token ?: $this->config->getBotToken($botKey);
        if (!$botToken) {
            return TelegramDeliveryResult::failure("No Telegram bot token configured.");
        }

        try {
            $response = $this->apiRequest("GET", "getMe", $botToken, 10);
            $data = $response->json() ?: [];

            if ($response->successful() && ($data["ok"] ?? false)) {
                $bot = $data["result"] ?? [];
                return TelegramDeliveryResult::success(
                    "Bot connected: @" . ($bot["username"] ?? "unknown") . " (" . ($bot["first_name"] ?? "Telegram Bot") . ").",
                    $bot
                );
            }

            return TelegramDeliveryResult::failure("Invalid bot token.", $data ?: null);
        } catch (\Throwable $e) {
            return TelegramDeliveryResult::failure("Error: " . $e->getMessage());
        }
    }

    public function setWebhook(?string $url = null, ?string $botKey = null): TelegramDeliveryResult
    {
        $botToken = $this->config->getBotToken($botKey);
        if (!$botToken) {
            return TelegramDeliveryResult::failure("No Telegram bot token configured.");
        }

        $targetUrl = $url ?: route("telegram.webhook");
        $secretToken = $botKey !== null && $targetUrl === route('telegram.webhook.account',['botKey'=>$botKey])
            ? $this->config->getBoundWebhookSecret($botKey) : $this->config->getWebhookSecretToken();
        if (!$secretToken) {
            return TelegramDeliveryResult::failure("Telegram webhook authentication is not configured.");
        }

        try {
            $response = $this->apiRequest("POST", "setWebhook", $botToken, 15, [
                "url" => $targetUrl,
                "secret_token" => $secretToken,
            ]);
            $data = $response->json() ?: [];

            if ($response->successful() && ($data["ok"] ?? false)) {
                return TelegramDeliveryResult::success("Webhook set successfully to " . $targetUrl, ["result" => $data["result"] ?? null, "url" => $targetUrl]);
            }

            return TelegramDeliveryResult::failure("Failed to set webhook: " . ($data["description"] ?? "Unknown error"), $data ?: null);
        } catch (\Throwable $e) {
            return TelegramDeliveryResult::failure("Error: " . $e->getMessage());
        }
    }

    public function getWebhookInfo(?string $botKey = null): array
    {
        $botToken = $this->config->getBotToken($botKey);
        if (!$botToken) {
            return ["url" => "", "pending_update_count" => 0];
        }

        try {
            $response = $this->apiRequest("GET", "getWebhookInfo", $botToken, 10);
            $data = $response->json() ?: [];

            if ($response->successful() && ($data["ok"] ?? false)) {
                return $data["result"] ?? [];
            }
        } catch (\Throwable) {
        }

        return ["url" => "", "pending_update_count" => 0];
    }

    public function sendText(string $chatId, string $message, array $options = []): TelegramDeliveryResult
    {
        $botKey = $options["bot_key"] ?? null;
        unset($options["bot_key"]);

        return $this->sendPayload($chatId, array_merge([
            "text" => $message,
            "parse_mode" => $options["parse_mode"] ?? "HTML",
            "disable_web_page_preview" => $options["disable_web_page_preview"] ?? true,
        ], $options), $botKey);
    }

    public function sendRichMessage(string $chatId, string $message, array $buttons, array $options = []): TelegramDeliveryResult
    {
        $botKey = $options["bot_key"] ?? null;
        unset($options["bot_key"]);

        return $this->sendPayload($chatId, array_merge([
            "text" => $message,
            "parse_mode" => $options["parse_mode"] ?? "HTML",
            "reply_markup" => json_encode(["inline_keyboard" => $buttons]),
        ], $options), $botKey);
    }

    public function answerCallbackQuery(string $callbackQueryId, string $message = "", array $options = []): TelegramDeliveryResult
    {
        $botKey = $options["bot_key"] ?? null;
        unset($options["bot_key"]);

        $botToken = $this->config->getBotToken($botKey);
        if (!$botToken) {
            return TelegramDeliveryResult::failure("No Telegram bot token configured.");
        }

        try {
            $payload = array_merge([
                "callback_query_id" => $callbackQueryId,
                "text" => $message,
                "show_alert" => false,
            ], $options);
            $response = $this->apiRequest("POST", "answerCallbackQuery", $botToken, 10, $payload);
            $data = $response->json() ?: [];

            if ($response->successful() && ($data["ok"] ?? false)) {
                return TelegramDeliveryResult::success("Callback answered.", $data["result"] ?? null);
            }

            return TelegramDeliveryResult::failure("Telegram callback error: " . ($data["description"] ?? "Unknown"), $data ?: null);
        } catch (\Throwable $e) {
            return TelegramDeliveryResult::failure("Error: " . $e->getMessage());
        }
    }

    protected function sendPayload(string $chatId, array $payload, ?string $botKey = null): TelegramDeliveryResult
    {
        $botToken = $this->config->getBotToken($botKey);
        if (!$botToken) {
            return TelegramDeliveryResult::failure("No Telegram bot token configured.");
        }

        try {
            $response = $this->apiRequest("POST", "sendMessage", $botToken, 15, array_merge($payload, ["chat_id" => $chatId]));
            $data = $response->json() ?: [];

            if ($response->successful() && ($data["ok"] ?? false)) {
                return TelegramDeliveryResult::success("Message sent.", [
                    "message_id" => $data["result"]["message_id"] ?? null,
                    "chat_id" => $chatId,
                ]);
            }

            return TelegramDeliveryResult::failure("Telegram error: " . ($data["description"] ?? "Unknown"), $data ?: null);
        } catch (\Throwable $e) {
            return TelegramDeliveryResult::failure("Error: " . $e->getMessage());
        }
    }

    /**
     * Sends a bot request through Core and preserves Telegram's JSON wire format.
     *
     * @param array<string, mixed>|null $payload
     */
    private function apiRequest(string $method, string $operation, string $botToken, int $timeout, ?array $payload = null): OutboundHttpResponse
    {
        // Summary: Send bot API calls through the guarded transport.
        // Issue: Laravel's HTTP facade sent these operations outside Core's destination policy.
        // Solution: Core pins Telegram's destination while retaining the token path, timeouts and payload.
        // Test: test_webhook_registration_sends_the_same_secret_token_to_telegram.
        $headers = ['User-Agent' => Utils::defaultUserAgent()];
        if ($payload !== null) {
            $headers['Content-Type'] = 'application/json';
        }

        return app(SafeOutboundHttpClient::class)->request($method, $this->buildUrl($operation, $botToken), [
            'headers' => $headers,
            'body' => $payload === null ? null : json_encode($payload, JSON_THROW_ON_ERROR),
            'timeout' => $timeout,
            'max_redirects' => 5,
        ]);
    }

    protected function buildUrl(string $method, string $token): string
    {
        return "https://api.telegram.org/bot" . $token . "/" . $method;
    }
}
