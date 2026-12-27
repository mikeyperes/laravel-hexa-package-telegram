<?php

namespace HexaPackageSmokeTests\LaravelHexaPackageTelegram;

use hexa_package_telegram\Contracts\TelegramPushContract;
use hexa_package_telegram\DTOs\TelegramDeliveryResult;
use hexa_package_telegram\Services\TelegramService;
use Mockery;
use Tests\TestCase;

/** The older entry point hands over messages as they are and words none itself. */
final class TelegramServiceTest extends TestCase
{
    /** Text, buttons and chat reach the delivery unchanged; a stand-in takes them and nothing is sent. */
    public function test_messages_are_handed_over_unchanged(): void
    {
        $answer = TelegramDeliveryResult::failure('Kept by the test.');
        $push = Mockery::mock(TelegramPushContract::class);
        $push->shouldReceive('sendText')->once()->with('Hello', null)->andReturn($answer);
        $push->shouldReceive('sendRichMessage')->once()->with('Choose', [[['text' => 'Yes', 'callback_data' => 'yes']]], '5')->andReturn($answer);
        $this->app->instance(TelegramPushContract::class, $push);
        $service = $this->app->make(TelegramService::class);

        $this->assertSame($answer->toArray(), $service->sendMessage('Hello'));
        $this->assertSame($answer->toArray(), $service->sendMessageWithButtons('Choose', [[['text' => 'Yes', 'callback_data' => 'yes']]], '5'));
    }

    /** No message about an article is worded in this package. */
    public function test_it_words_no_message_of_an_app(): void
    {
        $this->assertStringNotContainsStringIgnoringCase('article', (string) file_get_contents(dirname(__DIR__, 2).'/src/Services/TelegramService.php'));
    }
}
