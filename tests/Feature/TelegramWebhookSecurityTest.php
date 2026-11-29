<?php

namespace HexaPackageSmokeTests\LaravelHexaPackageTelegram;

use hexa_core\Services\CredentialService;
use hexa_package_telegram\Domains\Bot\TelegramBotClient;
use hexa_package_telegram\Domains\Config\TelegramConfigRepository;
use hexa_package_telegram\Domains\Webhooks\TelegramWebhookService;
use hexa_package_telegram\Http\Controllers\TelegramWebhookController;
use hexa_core\Security\Http\OutboundHttpRequest;
use hexa_core\Security\Http\OutboundHttpResponse;
use hexa_core\Security\Http\OutboundUrlGuard;
use hexa_core\Security\Http\SafeOutboundHttpClient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Mockery;
use Tests\TestCase;

class TelegramWebhookSecurityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'telegram.webhook_max_payload_bytes' => 1048576,
            'telegram.webhook_secret_token' => 'configured-webhook-secret',
        ]);
    }

    public function test_missing_or_invalid_secret_is_rejected_without_dispatch(): void
    {
        $webhooks = Mockery::mock(TelegramWebhookService::class);
        $webhooks->shouldNotReceive('handleIncomingUpdate');
        $config = Mockery::mock(TelegramConfigRepository::class);
        $config->shouldReceive('getWebhookSecretToken')->twice()->andReturn('configured-webhook-secret');
        $controller = new TelegramWebhookController($webhooks, $config);

        $missing = $controller->handle($this->request(['update_id' => 1]));
        $invalid = $controller->handle($this->request(['update_id' => 2], 'wrong-secret'));

        $this->assertSame(403, $missing->getStatusCode());
        $this->assertSame(403, $invalid->getStatusCode());
        $this->assertStringContainsString('no-store', (string) $missing->headers->get('Cache-Control'));
    }

    public function test_valid_secret_dispatches_the_update_and_disables_caching(): void
    {
        $payload = ['update_id' => 123, 'message' => ['text' => 'hello']];
        $webhooks = Mockery::mock(TelegramWebhookService::class);
        $webhooks->shouldReceive('handleIncomingUpdate')->once()->with($payload);
        $config = Mockery::mock(TelegramConfigRepository::class);
        $config->shouldReceive('getWebhookSecretToken')->once()->andReturn('configured-webhook-secret');

        $response = (new TelegramWebhookController($webhooks, $config))->handle(
            $this->request($payload, 'configured-webhook-secret'),
        );

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('ok', $response->getContent());
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }

    public function test_payload_size_is_bounded_before_dispatch(): void
    {
        config(['telegram.webhook_max_payload_bytes' => 1024]);
        $webhooks = Mockery::mock(TelegramWebhookService::class);
        $webhooks->shouldNotReceive('handleIncomingUpdate');
        $config = Mockery::mock(TelegramConfigRepository::class);
        $config->shouldReceive('getWebhookSecretToken')->once()->andReturn('configured-webhook-secret');

        $response = (new TelegramWebhookController($webhooks, $config))->handle(
            $this->request(['update_id' => 123, 'message' => ['text' => str_repeat('x', 2048)]], 'configured-webhook-secret'),
        );

        $this->assertSame(413, $response->getStatusCode());
    }

    public function test_webhook_registration_sends_the_same_secret_token_to_telegram(): void
    {
        $requests = [];
        $this->app->instance(SafeOutboundHttpClient::class, new SafeOutboundHttpClient(
            new OutboundUrlGuard(static fn (): array => ['93.184.216.34']),
            static function (OutboundHttpRequest $request) use (&$requests): OutboundHttpResponse {
                $requests[] = $request;

                return new OutboundHttpResponse(200, [], '{"ok":true,"result":true}');
            },
        ));
        $config = Mockery::mock(TelegramConfigRepository::class);
        $config->shouldReceive('getBotToken')->once()->with('alerts')->andReturn('123456:bot-token');
        $config->shouldReceive('getWebhookSecretToken')->once()->andReturn('configured-webhook-secret');

        (new TelegramBotClient($config))->setWebhook('https://example.test/telegram/webhook', 'alerts');

        $this->assertCount(1, $requests);
        $request = $requests[0];
        $payload = json_decode($request->body, true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('POST', $request->method);
        $this->assertSame('https://api.telegram.org/bot123456:bot-token/setWebhook', $request->target->url);
        $this->assertSame('https://example.test/telegram/webhook', $payload['url']);
        $this->assertSame('configured-webhook-secret', $payload['secret_token']);
    }

    public function test_repository_derives_a_stable_secret_when_no_explicit_token_exists(): void
    {
        config([
            'telegram.webhook_secret_token' => '',
            'app.key' => 'base64:application-key-material',
        ]);
        $credentials = Mockery::mock(CredentialService::class);
        $repository = new TelegramConfigRepository($credentials);

        $secret = $repository->getWebhookSecretToken();

        $this->assertSame(64, strlen((string) $secret));
        $this->assertMatchesRegularExpression('/\A[a-f0-9]{64}\z/', (string) $secret);
        $this->assertSame($secret, $repository->getWebhookSecretToken());
    }

    public function test_public_webhook_route_has_the_named_throttle(): void
    {
        $route = Route::getRoutes()->getByName('telegram.webhook');

        $this->assertNotNull($route);
        $this->assertContains('throttle:telegram-webhook', $route->gatherMiddleware());
    }

    public function test_account_secret_and_server_identity_are_bound(): void
    {
        $config=Mockery::mock(TelegramConfigRepository::class);
        $config->shouldReceive('getBoundWebhookSecret')->twice()->with('review')->andReturn('review-secret');
        $webhooks=Mockery::mock(TelegramWebhookService::class);
        $payload=['update_id'=>5,'message'=>['text'=>'approve'],'_hexa_transport'=>['channel'=>'telegram','account'=>'other']];
        $expected=$payload;$expected['_hexa_transport']=['channel'=>'telegram','account'=>'review'];
        $webhooks->shouldReceive('handleIncomingUpdate')->once()->with($expected);
        $controller=new TelegramWebhookController($webhooks,$config);
        $this->assertSame(403,$controller->handle($this->request($payload,'other-secret'),'review')->getStatusCode());
        $this->assertSame(200,$controller->handle($this->request($payload,'review-secret'),'review')->getStatusCode());
    }

    public function test_legacy_webhook_cannot_forge_account_authority(): void
    {
        $payload=['update_id'=>6,'_hexa_transport'=>['channel'=>'telegram','account'=>'review']];
        $config=Mockery::mock(TelegramConfigRepository::class);
        $config->shouldReceive('getWebhookSecretToken')->once()->andReturn('legacy-secret');
        $webhooks=Mockery::mock(TelegramWebhookService::class);
        $webhooks->shouldReceive('handleIncomingUpdate')->once()->with(['update_id'=>6]);
        $this->assertSame(200,(new TelegramWebhookController($webhooks,$config))->handle($this->request($payload,'legacy-secret'))->getStatusCode());
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function request(array $payload, ?string $secret = null): Request
    {
        $server = ['CONTENT_TYPE' => 'application/json'];
        if ($secret !== null) {
            $server['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] = $secret;
        }

        return Request::create(
            '/telegram/webhook',
            'POST',
            [],
            [],
            [],
            $server,
            json_encode($payload, JSON_THROW_ON_ERROR),
        );
    }
}
