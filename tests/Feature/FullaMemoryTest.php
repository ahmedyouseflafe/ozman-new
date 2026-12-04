<?php

namespace Tests\Feature;

use App\Models\{ApiToken, CustomerMemory, User};
use App\Services\Assistant\CustomerAssistantTools;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Fulla remembers what a customer tells her about themselves; they see it, delete it, or turn it off. */
class FullaMemoryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.anthropic.key' => 'test-key', 'services.anthropic.customer_assistant.enabled' => true,
            'services.anthropic.customer_assistant.daily_limit' => 40, 'services.anthropic.customer_assistant.site_daily_limit' => 3000,
            'services.azure_speech.key' => null, 'services.gemini_tts.key' => null]);
    }

    private function tool(string $name, array $input, User $user): array
    {
        $cards = [];

        return app(CustomerAssistantTools::class)->run($name, $input, $user, $cards);
    }

    public function test_she_keeps_what_they_said_updates_it_and_uses_it_next_time(): void
    {
        $customer = User::factory()->create(['role' => 'customer', 'is_active' => true]);
        $onion = $this->tool('remember', ['kind' => 'avoid', 'fact' => 'ما بياكل بصل', 'customer_said_it' => true], $customer);
        $this->assertTrue($onion['kept']);
        $this->assertSame($onion['id'], $this->tool('remember', ['kind' => 'avoid', 'fact' => 'ما بياكل بصل', 'customer_said_it' => true], $customer)['id']);
        $this->assertArrayHasKey('error', $this->tool('remember', ['kind' => 'taste', 'fact' => 'يمكن بحب الحار', 'customer_said_it' => false], $customer));
        $size = $this->tool('remember', ['kind' => 'size', 'fact' => 'مقاس القميص M', 'customer_said_it' => true], $customer)['id'];
        $this->tool('remember', ['kind' => 'size', 'fact' => 'مقاس القميص L', 'replaces' => $size, 'customer_said_it' => true], $customer);
        $this->assertSame(['ما بياكل بصل', 'مقاس القميص L'], $customer->fullaMemories()->orderBy('id')->pluck('fact')->all());

        Http::fake(['api.anthropic.com/*' => Http::response(['content' => [['type' => 'text', 'text' => 'أهلين']], 'stop_reason' => 'end_turn', 'usage' => ['input_tokens' => 5, 'output_tokens' => 5]])]);
        $this->actingAs($customer)->postJson(route('customer-assistant.send'), ['message' => 'بدي برغر'])->assertOk();
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->data()['system'], "[{$onion['id']}] avoid: ما بياكل بصل")
            && str_contains($r->data()['system'], 'size: مقاس القميص L')
            && collect($r->data()['tools'])->pluck('name')->contains('remember'));
    }

    public function test_turned_off_she_keeps_nothing_and_forgets_on_request(): void
    {
        $customer = User::factory()->create(['role' => 'customer', 'is_active' => true]);
        $customer->fullaMemories()->create(['kind' => 'place', 'fact' => 'ساكن بالخليل']);
        $customer->fullaMemories()->create(['kind' => 'taste', 'fact' => 'بحب الحار']);
        $this->assertSame(1, $this->tool('forget', ['id' => $customer->fullaMemories()->first()->id], $customer)['forgotten']);
        $this->assertSame(1, $this->tool('forget', ['all' => true], $customer)['forgotten']);

        $customer->update(['fulla_memory' => false]);
        $this->assertArrayHasKey('error', $this->tool('remember', ['kind' => 'taste', 'fact' => 'بحب الحار', 'customer_said_it' => true], $customer->fresh()));
        $this->assertSame(0, CustomerMemory::count());
    }

    public function test_the_account_page_and_the_app_show_delete_and_switch_it(): void
    {
        $customer = User::factory()->create(['role' => 'customer', 'is_active' => true]);
        $other = User::factory()->create(['role' => 'customer', 'is_active' => true]);
        $mine = $customer->fullaMemories()->create(['kind' => 'avoid', 'fact' => 'عندي حساسية من الفستق']);
        $theirs = $other->fullaMemories()->create(['kind' => 'taste', 'fact' => 'بحب الحلو']);

        $this->actingAs($customer)->get(route('community.account', ['tab' => 'settings']))->assertOk()
            ->assertSee('شو بتعرف فلة عني')->assertSee('عندي حساسية من الفستق')->assertDontSee('بحب الحلو');
        $this->actingAs($customer)->delete(route('community.fulla-memory.destroy', $theirs->id))->assertRedirect();
        $this->assertModelExists($theirs);
        $this->actingAs($customer)->delete(route('community.fulla-memory.destroy', $mine->id))->assertRedirect();
        $this->assertModelMissing($mine);
        $this->actingAs($customer)->put(route('community.fulla-memory.toggle'), ['enabled' => 0])->assertRedirect();
        $this->assertFalse($customer->fresh()->fulla_memory);

        [, $token] = ApiToken::issue($customer);
        $h = ['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json'];
        $customer->fullaMemories()->create(['kind' => 'usual', 'fact' => 'برغر لحم بدون بصل']);
        $this->getJson('/api/v1/me/fulla-memory', $h)->assertOk()->assertJsonPath('enabled', false)->assertJsonPath('memories.0.fact', 'برغر لحم بدون بصل');
        $this->putJson('/api/v1/me/fulla-memory', ['enabled' => true], $h)->assertOk()->assertJsonPath('enabled', true);
        $this->deleteJson('/api/v1/me/fulla-memory', [], $h)->assertOk();
        $this->assertSame(0, $customer->fullaMemories()->count());
        $this->assertSame(1, $other->fullaMemories()->count());
    }

    public function test_privacy_page_explains_the_memory(): void
    {
        $this->get(route('policies.privacy'))->assertOk()->assertSee('ذاكرة فُلّة')->assertSee('شو بتعرف فلة عني');
    }
}
