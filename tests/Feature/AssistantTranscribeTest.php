<?php

namespace Tests\Feature;

use App\Models\{ApiToken, User};
use App\Services\Assistant\Transcriber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AssistantTranscribeTest extends TestCase
{
    use RefreshDatabase;

    private function auth(): array
    {
        [, $plain] = ApiToken::issue(User::factory()->create(['role' => 'customer', 'is_active' => true]));

        return ['Authorization' => 'Bearer '.$plain, 'Accept' => 'application/json'];
    }

    private function wav(): UploadedFile
    {
        // A tiny real WAV header plus silence, so the upload is a genuine audio file.
        $data = str_repeat("\0", 3200);
        $header = 'RIFF'.pack('V', 36 + strlen($data)).'WAVEfmt '.pack('VvvVVvv', 16, 1, 1, 16000, 32000, 2, 16).'data'.pack('V', strlen($data));

        return UploadedFile::fake()->createWithContent('speech.wav', $header.$data);
    }

    public function test_a_recorded_sentence_comes_back_as_words(): void
    {
        config(['services.openai.key' => 'sk-test', 'services.openai.transcribe_model' => 'gpt-4o-mini-transcribe']);
        Http::fake(['api.openai.com/v1/audio/transcriptions' => Http::response(['text' => ' بدي شاورما  بدون بصل '])]);

        $this->post('/api/v1/assistant/transcribe', ['audio' => $this->wav(), 'lang' => 'ar'], $this->auth())
            ->assertOk()->assertExactJson(['text' => 'بدي شاورما بدون بصل']);

        Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer sk-test')
            && str_contains($request->body(), 'gpt-4o-mini-transcribe')
            && str_contains($request->body(), 'name="language"')
            && str_contains($request->body(), 'filename="speech.wav"'));
    }

    public function test_without_a_key_the_app_is_told_to_use_the_phone(): void
    {
        config(['services.openai.key' => null]);
        Http::fake();

        $this->post('/api/v1/assistant/transcribe', ['audio' => $this->wav()], $this->auth())->assertStatus(503);
        Http::assertNothingSent();
    }

    public function test_a_failing_service_is_a_503_and_not_an_error_page(): void
    {
        config(['services.openai.key' => 'sk-test']);
        Http::fake(['api.openai.com/*' => Http::response(['error' => ['message' => 'quota']], 429)]);

        $this->post('/api/v1/assistant/transcribe', ['audio' => $this->wav()], $this->auth())->assertStatus(503);
    }

    public function test_only_audio_is_accepted_and_only_from_signed_in_people(): void
    {
        config(['services.openai.key' => 'sk-test']);
        Http::fake();

        $this->post('/api/v1/assistant/transcribe', ['audio' => UploadedFile::fake()->create('x.php', 10, 'text/x-php')], $this->auth())
            ->assertStatus(422);
        $this->post('/api/v1/assistant/transcribe', ['audio' => $this->wav()], ['Accept' => 'application/json'])->assertStatus(401);
        Http::assertNothingSent();
    }

    public function test_unclear_audio_that_comes_back_as_the_hint_is_nothing_said(): void
    {
        config(['services.openai.key' => 'sk-test']);
        Http::fake(['api.openai.com/v1/audio/transcriptions' => Http::response(['text' => 'محادثة بالعامية الفلسطينية مع فلة، مساعدة التسوق.'])]);

        $this->post('/api/v1/assistant/transcribe', ['audio' => $this->wav(), 'lang' => 'ar'], $this->auth())
            ->assertOk()->assertExactJson(['text' => '']);
        $this->assertFalse(Transcriber::echoesHint('بدي فلة تجيبلي شاورما', 'محادثة مع فلة'));
        $this->assertFalse(Transcriber::echoesHint('فلة', 'محادثة مع فلة'));
    }

    public function test_words_invented_from_silence_are_dropped(): void
    {
        $this->assertSame('', Transcriber::clean('ترجمة نانسي قنقر'));
        $this->assertSame('', Transcriber::clean('  اشتركوا في القناة!  '));
        $this->assertSame('', Transcriber::clean('...'));
        $this->assertSame('Thanks', Transcriber::clean('Thanks'));
        $this->assertSame('بدي كنافة، شكرا للمشاهدة ما بدي', Transcriber::clean('بدي كنافة، شكرا للمشاهدة ما بدي'));
    }
}
