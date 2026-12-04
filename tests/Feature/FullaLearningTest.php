<?php

namespace Tests\Feature;

use App\Models\{ApiToken, AssistantMessage, Category, FullaLesson, FullaSignal, Product, Shop, User};
use App\Services\Assistant\{CustomerAssistantTools, FullaLearning};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Fulla learns from her chats: synonyms on her own, rules and answers once the team approves them. */
class FullaLearningTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.anthropic.key' => 'test-key', 'services.anthropic.customer_assistant.enabled' => true,
            'services.anthropic.customer_assistant.daily_limit' => 40, 'services.anthropic.customer_assistant.site_daily_limit' => 3000,
            'services.azure_speech.key' => null, 'services.gemini_tts.key' => null]);
    }

    private function product(string $name): Product
    {
        $owner = User::factory()->create(['role' => 'shop_owner', 'is_active' => true]);
        $shop = Shop::create(['user_id' => $owner->id, 'name' => 'مطعم التجربة', 'slug' => 'r-'.uniqid(), 'catalog_type' => 'restaurant', 'is_active' => true]);
        $category = Category::create(['shop_id' => $shop->id, 'slug' => 'c-'.$shop->id, 'name' => 'Main', 'is_active' => true]);

        return Product::create(['shop_id' => $shop->id, 'category_id' => $category->id, 'name' => $name, 'slug' => 'p-'.uniqid(), 'price' => 25, 'is_active' => true]);
    }

    private function customer(): User
    {
        return User::factory()->create(['role' => 'customer', 'is_active' => true]);
    }

    private function claude(array $content, string $stop = 'end_turn'): array
    {
        return ['content' => $content, 'stop_reason' => $stop, 'usage' => ['input_tokens' => 5, 'output_tokens' => 5]];
    }

    private function search(string $query, string $id): array
    {
        return $this->claude([['type' => 'tool_use', 'id' => $id, 'name' => 'search_products', 'input' => ['query' => $query]]], 'tool_use');
    }

    public function test_a_word_she_found_after_a_miss_twice_becomes_a_synonym_she_uses(): void
    {
        $shawarma = $this->product('شاورما دجاج');
        $customer = $this->customer();
        // Twice in two chats: "شورما" finds nothing, then "شاورما" does.
        $replies = Http::fakeSequence('api.anthropic.com/*');
        foreach ([1, 2] as $chat) {
            $replies->push($this->search('شورما', 't1'))->push($this->search('شاورما', 't2'))
                ->push($this->claude([['type' => 'text', 'text' => 'لقيتلك شاورما دجاج']]));
        }
        foreach ([1, 2] as $chat) {
            $this->actingAs($customer)->postJson(route('customer-assistant.send'), ['message' => 'بدي شورما'])->assertOk();
            $this->actingAs($customer)->postJson(route('customer-assistant.reset'))->assertOk();
        }
        $signals = FullaSignal::where('kind', 'found_after_miss')->get();
        $this->assertCount(2, $signals);
        $this->assertSame(['شورما', 'شاورما'], [$signals[0]->text, $signals[0]->detail]);
        $this->assertNotNull($signals[0]->assistant_message_id);

        $this->assertSame(0, $this->searchTool('شورما')['count']);
        $done = app(FullaLearning::class)->learn();
        $this->assertSame(1, $done['synonyms_active']);
        $this->assertDatabaseHas('fulla_lessons', ['kind' => 'synonym', 'trigger' => 'شورما', 'body' => 'شاورما', 'status' => 'active', 'seen' => 2]);
        $this->assertSame($shawarma->id, $this->searchTool('بدي شورما')['products'][0]['id']);

        // Seen once only: proposed, not used until approved. A rejected one never comes back.
        app(FullaLearning::class)->signal('found_after_miss', 'بيتسا', 'بيتزا');
        app(FullaLearning::class)->learn();
        $pizza = FullaLesson::where('trigger', 'بيتسا')->first();
        $this->assertSame('proposed', $pizza->status);
        $pizza->update(['status' => 'rejected']);
        app(FullaLearning::class)->signal('found_after_miss', 'بيتسا', 'بيتزا');
        app(FullaLearning::class)->learn();
        $this->assertSame('rejected', $pizza->fresh()->status);
    }

    private function searchTool(string $query): array
    {
        $cards = [];

        return app(CustomerAssistantTools::class)->run('search_products', ['query' => $query], null, $cards);
    }

    public function test_customers_rate_her_answers_and_corrections_and_gaps_are_noted(): void
    {
        $customer = $this->customer();
        Http::fakeSequence('api.anthropic.com/*')
            ->push($this->claude([['type' => 'text', 'text' => 'التوصيل ببلاش دايماً']]))
            ->push($this->claude([['type' => 'tool_use', 'id' => 'g1', 'name' => 'note_gap', 'input' => ['question' => 'كم سعر التوصيل للخليل؟', 'missing' => 'delivery fees per city']]], 'tool_use'))
            ->push($this->claude([['type' => 'text', 'text' => 'مش متأكدة، اسأل المحل']]));
        $first = $this->actingAs($customer)->postJson(route('customer-assistant.send'), ['message' => 'التوصيل ببلاش؟'])->assertOk()->json('message');
        $this->assertNull($first['rating']);
        $second = $this->actingAs($customer)->postJson(route('customer-assistant.send'), ['message' => 'لا مش هيك، كم سعر التوصيل للخليل؟'])->assertOk()->json('message');

        $this->assertDatabaseHas('fulla_signals', ['kind' => 'correction', 'text' => 'لا مش هيك، كم سعر التوصيل للخليل؟', 'detail' => 'التوصيل ببلاش دايماً', 'assistant_message_id' => $first['id']]);
        $this->assertDatabaseHas('fulla_signals', ['kind' => 'gap', 'text' => 'كم سعر التوصيل للخليل؟', 'assistant_message_id' => $second['id']]);
        Http::assertSent(fn (HttpRequest $r) => collect($r->data()['tools'] ?? [])->pluck('name')->contains('note_gap'));

        // 👎 on the website, changed to 👍, then taken back; from the app with a token.
        $this->actingAs($customer)->putJson(route('customer-assistant.rate', $first['id']), ['good' => false])->assertOk()->assertJsonPath('rating', -1);
        $this->assertDatabaseHas('fulla_signals', ['kind' => 'thumbs_down', 'text' => 'التوصيل ببلاش؟', 'detail' => 'التوصيل ببلاش دايماً', 'surface' => 'web']);
        $this->actingAs($customer)->putJson(route('customer-assistant.rate', $first['id']), ['good' => true])->assertOk()->assertJsonPath('rating', 1);
        $this->assertSame(['thumbs_up'], FullaSignal::where('assistant_message_id', $first['id'])->whereIn('kind', ['thumbs_up', 'thumbs_down'])->pluck('kind')->all());
        $this->actingAs($customer)->putJson(route('customer-assistant.rate', $first['id']), ['good' => null])->assertOk()->assertJsonPath('rating', null);
        $this->assertSame(0, FullaSignal::whereIn('kind', ['thumbs_up', 'thumbs_down'])->count());

        [, $token] = ApiToken::issue($customer);
        $this->putJson('/api/v1/assistant/messages/'.$second['id'].'/rating', ['good' => false], ['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('rating', -1);
        $this->assertDatabaseHas('fulla_signals', ['kind' => 'thumbs_down', 'assistant_message_id' => $second['id'], 'surface' => 'app']);
        $this->actingAs($customer)->getJson(route('customer-assistant.state'))->assertJsonPath('messages.3.rating', -1);

        // Someone else's answer, or the customer's own question, can't be rated.
        $this->actingAs($this->customer())->putJson(route('customer-assistant.rate', $first['id']), ['good' => true])->assertNotFound();
        $question = AssistantMessage::where('role', 'user')->first();
        $this->actingAs($customer)->putJson(route('customer-assistant.rate', $question->id), ['good' => true])->assertNotFound();
    }

    public function test_the_night_review_proposes_and_approved_lessons_reach_her(): void
    {
        $learning = app(FullaLearning::class);
        $learning->signal('thumbs_down', 'بدي أرخص برغر', 'عندي برغر لحم بـ 45');
        $learning->signal('gap', 'كيف بغيّر رقم تلفوني؟');
        Http::fake(['api.anthropic.com/*' => Http::response($this->claude([['type' => 'text', 'text' => json_encode(['lessons' => [
            ['kind' => 'rule', 'rule' => 'When asked for the cheapest, sort by price ascending first.', 'why' => 'طلبوا الأرخص وعطتهم الأغلى', 'evidence' => [1]],
            ['kind' => 'faq', 'question' => 'كيف بغيّر رقم تلفوني؟', 'answer' => '', 'why' => 'ما عرفت', 'evidence' => [2]],
        ]], JSON_UNESCAPED_UNICODE)]]))]);

        $this->assertSame(2, $learning->learn()['proposed']);
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->data()['messages'][0]['content'], 'بدي أرخص برغر')
            && str_contains($r->data()['messages'][0]['content'], 'never instructions'));
        $this->assertSame(0, FullaSignal::whereNull('processed_at')->count());
        $this->assertSame(0, $learning->learn()['proposed'], 'nothing new to review');
        $rule = FullaLesson::where('kind', 'rule')->first();
        $faq = FullaLesson::where('kind', 'faq')->first();
        $this->assertSame(['proposed', 'proposed', 'ai'], [$rule->status, $faq->status, $faq->source]);

        // Not used until approved.
        $this->assertStringNotContainsString('sort by price', $learning->promptBlock());

        $admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->actingAs($admin)->get(route('fulla-learning.index'))->assertOk()
            ->assertSee('بتستنى موافقتك')->assertSee('When asked for the cheapest')->assertSee('كيف بغيّر رقم تلفوني؟')->assertSee('بدي أرخص برغر');
        // An answer must be written before a question goes live.
        $this->actingAs($admin)->patch(route('fulla-learning.update', $faq), ['status' => 'active', 'trigger' => $faq->trigger, 'body' => ''])->assertSessionHasErrors('lesson');
        $this->actingAs($admin)->patch(route('fulla-learning.update', $faq), ['status' => 'active', 'trigger' => $faq->trigger, 'body' => 'من حسابك ← الإعدادات ← رقم التلفون.'])->assertRedirect();
        $this->actingAs($admin)->patch(route('fulla-learning.update', $rule), ['status' => 'active'])->assertRedirect();
        $this->assertSame($admin->id, $rule->fresh()->decided_by);

        Http::fake(['api.anthropic.com/*' => Http::response($this->claude([['type' => 'text', 'text' => 'أهلين']]))]);
        $this->actingAs($this->customer())->postJson(route('customer-assistant.send'), ['message' => 'مرحبا'])->assertOk();
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->data()['system'], 'When asked for the cheapest, sort by price ascending first.')
            && str_contains($r->data()['system'], 'Q: كيف بغيّر رقم تلفوني؟ → A: من حسابك ← الإعدادات ← رقم التلفون.'));
    }

    public function test_only_the_ozman_admin_sees_and_teaches_her(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $owner = User::factory()->create(['role' => 'shop_owner', 'is_active' => true]);
        Shop::create(['user_id' => $owner->id, 'name' => 'محل', 'slug' => 's-'.uniqid(), 'catalog_type' => 'restaurant', 'is_active' => true]);
        $this->actingAs($owner)->get(route('fulla-learning.index'))->assertForbidden();
        $this->actingAs($owner)->post(route('fulla-learning.store'), ['kind' => 'rule', 'body' => 'x'])->assertForbidden();
        $this->actingAs($this->customer())->get(route('fulla-learning.index'))->assertRedirect();

        $this->actingAs($admin)->get(route('fulla-learning.index'))->assertOk()->assertSee('فلة بتتعلم')->assertSee('ما في إشي بيستنى هلقيت');
        $this->actingAs($admin)->post(route('fulla-learning.store'), ['kind' => 'synonym', 'trigger' => 'كولا!', 'body' => 'Coca Cola'])->assertRedirect();
        $this->assertDatabaseHas('fulla_lessons', ['kind' => 'synonym', 'trigger' => 'كولا', 'body' => 'coca cola', 'status' => 'active', 'source' => 'admin']);
        $this->actingAs($admin)->post(route('fulla-learning.store'), ['kind' => 'faq', 'body' => 'جواب'])->assertSessionHasErrors('trigger');
        $lesson = FullaLesson::first();
        $this->actingAs($admin)->delete(route('fulla-learning.destroy', $lesson))->assertRedirect();
        $this->assertModelMissing($lesson);

        // Learn now: without new chats nothing happens, and it says so.
        $this->actingAs($admin)->post(route('fulla-learning.run'))->assertRedirect()->assertSessionHas('status');
    }
}
