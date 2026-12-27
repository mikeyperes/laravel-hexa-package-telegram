<?php

namespace HexaPackageSmokeTests\LaravelHexaPackageTelegram;

use hexa_core\Models\Setting;
use hexa_core\Models\User;
use hexa_core\TwoFactor\Services\SignInCodeChannels;
use hexa_package_telegram\Contracts\TelegramPushContract;
use hexa_package_telegram\Domains\Config\TelegramConfigRepository;
use hexa_package_telegram\Domains\TwoFactor\TelegramSignInChannel;
use hexa_package_telegram\DTOs\TelegramDeliveryResult;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Mockery;
use Tests\TestCase;

/** A person links Telegram, switches it on and signs in with it, through Hexa Core's own pages. No message leaves the test. */
class TelegramSignInTest extends TestCase
{
    /** @var list<array{0: string, 1: string}> Each chat and text handed to Telegram. */
    private array $messages = [];

    /** Makes the tables, a bot, and a stand-in for sending. */
    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('migrate', ['--force' => true])->assertExitCode(0);
        $this->withoutMiddleware(ValidateCsrfToken::class);
        Setting::setValue('telegram_bot_username', 'example_bot', 'integrations');
        Setting::setValue('telegram_bot_token', 'test-only', 'integrations');
        $push = Mockery::mock(TelegramPushContract::class);
        $push->shouldReceive('sendTextToChatId')->andReturnUsing(function (string $chat, string $text): TelegramDeliveryResult {
            $this->messages[] = [$chat, $text];

            return $chat === 'blocked' ? TelegramDeliveryResult::failure('Blocked.') : TelegramDeliveryResult::success('Sent.');
        });
        $this->app->instance(TelegramPushContract::class, $push);
        $this->app->forgetInstance(TelegramSignInChannel::class);
    }

    /** The package itself is the channel Core uses. */
    public function test_the_package_signs_up_with_core(): void
    {
        $channel = app(SignInCodeChannels::class)->find('telegram');

        $this->assertInstanceOf(TelegramSignInChannel::class, $channel);
        $this->assertSame([true, 'example_bot', route('settings.telegram')], [$channel->isReady(), $channel->accountName(), route($channel->settingsRoute())]);
    }

    /** From the link in the bot to the code at the next sign-in. */
    public function test_a_person_links_telegram_and_signs_in_with_its_code(): void
    {
        $user = $this->person();
        $this->actingAs($user);
        $link = $this->postJson('/profile/two-factor/enable-telegram')->assertJson(['success' => true])->json();
        $this->assertSame('https://t.me/example_bot?start='.$link['token'], $link['bot_link']);

        app(TelegramSignInChannel::class)->handleWebhook($this->written('/start '.$link['token']));
        $this->actingAs($user->fresh())->postJson('/profile/two-factor/check-telegram')->assertJson(['linked' => true, 'confirmed' => false, 'username' => 'someone']);
        $this->postJson('/profile/two-factor/send-telegram-code')->assertJson(['success' => true]);
        $this->postJson('/profile/two-factor/confirm-telegram', ['code' => $this->lastCode()])->assertJson(['success' => true]);

        $this->app['session']->flush();
        $this->actingAs($user->fresh())->get('/two-factor/challenge')->assertOk();
        $this->assertSame('55', end($this->messages)[0]);
        $this->postJson('/two-factor/verify', ['code' => $this->lastCode()])->assertJson(['success' => true]);
    }

    /** A link works once, and a stranger's words link nobody. */
    public function test_a_used_or_unknown_link_links_nobody(): void
    {
        $user = $this->person();
        $channel = app(TelegramSignInChannel::class);
        $token = $channel->beginLink($user)['token'];
        $channel->handleWebhook($this->written('/start unknown'));
        $this->assertNull($user->fresh()->telegram_chat_id);

        $channel->handleWebhook($this->written('/start '.$token));
        $channel->handleWebhook($this->written('/start '.$token, 99));
        $this->assertSame('55', (string) $user->fresh()->telegram_chat_id);
        $this->assertStringContainsString('Invalid or expired', end($this->messages)[1]);
    }

    /** Core learns when a code could not be delivered. */
    public function test_a_code_that_does_not_arrive_is_reported(): void
    {
        $user = $this->person();
        $this->assertFalse(app(TelegramSignInChannel::class)->sendCode($user, '123456'));
        $user->forceFill(['telegram_chat_id' => 'blocked'])->save();
        $this->assertFalse(app(TelegramSignInChannel::class)->sendCode($user, '123456'));
    }

    /** The package reads its first bot from its own settings file, and a saved bot comes first. */
    public function test_the_first_bot_can_come_from_the_packages_own_settings_file(): void
    {
        config(['telegram.bot_token' => 'from-file', 'telegram.bot_username' => '@file_bot']);
        $bots = app(TelegramConfigRepository::class);
        $this->assertSame(['test-only', 'example_bot'], [$bots->getBotToken(), $bots->getBotUsername()]);

        Setting::setValue('telegram_bot_username', '', 'integrations');
        Setting::setValue('telegram_bot_token', '', 'integrations');
        $this->assertSame(['from-file', 'file_bot'], [$bots->getBotToken(), $bots->getBotUsername()]);
    }

    /** Gives the code in the last message. */
    private function lastCode(): string
    {
        $this->assertSame(1, preg_match('/2FA code: (\d{6})\n/', end($this->messages)[1], $found));

        return $found[1];
    }

    /** Builds what Telegram sends when somebody writes to the bot. */
    private function written(string $text, int $chat = 55): array
    {
        return ['message' => ['text' => $text, 'chat' => ['id' => $chat], 'from' => ['username' => 'someone']]];
    }

    /** Makes one administrator without a second sign-in step. */
    private function person(): User
    {
        $user = new User;
        $user->forceFill(['name' => 'Person', 'email' => 'person@example.com', 'password' => 'not-used', 'role' => 'admin'])->save();

        return $user->fresh();
    }
}
