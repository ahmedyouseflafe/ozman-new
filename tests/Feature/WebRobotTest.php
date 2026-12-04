<?php

namespace Tests\Feature;

use App\Models\{Category, FrontOrder, Product, Shop, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Fulla the robot on the website: the same abilities as in the app (her basket, opening pages, sending orders). */
class WebRobotTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.anthropic.key' => 'test-key', 'services.anthropic.customer_assistant.enabled' => true,
            'services.anthropic.customer_assistant.daily_limit' => 40, 'services.anthropic.customer_assistant.site_daily_limit' => 3000,
            'services.azure_speech.key' => null, 'services.gemini_tts.key' => null]);
    }

    private function shop(string $type): Shop
    {
        $owner = User::factory()->create(['role' => 'shop_owner', 'is_active' => true]);

        return Shop::create(['user_id' => $owner->id, 'name' => 'Demo '.$type, 'slug' => $type.'-'.uniqid(), 'catalog_type' => $type,
            'is_active' => true, 'is_accepting_orders' => true]);
    }

    private function product(Shop $shop, string $name, float $price): Product
    {
        $category = Category::firstOrCreate(['shop_id' => $shop->id, 'slug' => 'c-'.$shop->id], ['name' => 'Main', 'is_active' => true]);

        return Product::create(['shop_id' => $shop->id, 'category_id' => $category->id, 'name' => $name, 'slug' => 'p-'.uniqid(), 'price' => $price, 'is_active' => true]);
    }

    private function reply(array $content, string $stop): array
    {
        return ['content' => $content, 'stop_reason' => $stop, 'usage' => ['input_tokens' => 50, 'output_tokens' => 10]];
    }

    public function test_on_the_website_the_robot_opens_pages_sends_and_points_at_the_websites_buttons(): void
    {
        $shop = $this->shop('sweets');
        $kunafa = $this->product($shop, 'كنافة', 70);
        $customer = User::factory()->create(['role' => 'customer', 'is_active' => true]);
        Http::fake(['api.anthropic.com/*' => Http::sequence()
            ->push($this->reply([['type' => 'tool_use', 'id' => 't1', 'name' => 'open_page', 'input' => ['page' => 'product', 'id' => $kunafa->id]]], 'tool_use'))
            ->push($this->reply([['type' => 'text', 'text' => 'هيو قدامك']], 'end_turn'))]);

        $this->actingAs($customer)->postJson(route('customer-assistant.send'), ['message' => 'ورجيني الكنافة', 'via' => 'robot', 'surface' => 'web',
            'screen' => 'Demo sweets | حلويات', 'basket' => [['key' => 'L1', 'name' => 'كيك', 'qty' => 1, 'shop' => 'Demo sweets', 'price' => 120]]])
            ->assertOk()
            ->assertJsonPath('message.open.page', 'product')
            ->assertJsonPath('message.open.url', route('share.product', $kunafa));

        Http::assertSent(function (HttpRequest $request) {
            $tools = collect($request->data()['tools'] ?? [])->pluck('name');

            $guide = collect($request->data()['tools'] ?? [])->firstWhere('name', 'guide_to');
            $spots = $guide['input_schema']['properties']['steps']['items']['properties']['spot']['enum'] ?? [];

            return $tools->contains('open_page') && $tools->contains('send_order')
                && in_array('page.cart', $spots, true) && in_array('fulla.basket', $spots, true) && ! in_array('nav.cart', $spots, true)
                && str_contains($request->data()['system'], "robot girl flying over the Ozman website's pages")
                && str_contains($request->data()['system'], 'L1 = 1× كيك from Demo sweets');
        });
    }

    public function test_on_the_website_she_flies_only_to_website_spots(): void
    {
        $tools = app(\App\Services\Assistant\CustomerAssistantTools::class);
        $tools->robot = true;
        $tools->surface = 'web';
        $cards = [];
        $tools->run('guide_to', ['steps' => [['spot' => 'page.cart', 'say' => 'اكبس هون'], ['spot' => 'nav.cart', 'say' => 'x']]], null, $cards);
        $this->assertSame([['spot' => 'page.cart', 'say' => 'اكبس هون']], \App\Services\Assistant\CustomerAssistantTools::cardsFor($cards)['guide']);
        $this->assertArrayHasKey('error', $tools->run('guide_to', ['steps' => [['spot' => 'nav.home', 'say' => 'x']]], null, $cards));
    }

    public function test_in_the_app_the_robot_still_points_at_buttons(): void
    {
        $customer = User::factory()->create(['role' => 'customer', 'is_active' => true]);
        Http::fake(['api.anthropic.com/*' => Http::response($this->reply([['type' => 'text', 'text' => 'أهلين']], 'end_turn'))]);
        $this->actingAs($customer)->postJson(route('customer-assistant.send'), ['message' => 'مرحبا', 'via' => 'robot'])->assertOk();

        Http::assertSent(function (HttpRequest $request) {
            $guide = collect($request->data()['tools'] ?? [])->firstWhere('name', 'guide_to');

            return in_array('nav.cart', $guide['input_schema']['properties']['steps']['items']['properties']['spot']['enum'] ?? [], true)
                && str_contains($request->data()['system'], "flying over the app's screens");
        });
    }

    public function test_the_website_basket_sends_an_order_for_the_signed_in_customer_only(): void
    {
        $shop = $this->shop('sweets');
        $kunafa = $this->product($shop, 'كنافة', 70);
        $customer = User::factory()->create(['role' => 'customer', 'is_active' => true, 'phone' => '0599123456']);

        $this->postJson(route('customer-assistant.orders.shop', $shop->id), ['order_type' => 'pickup', 'items' => [['product_id' => $kunafa->id, 'qty' => 2]]])
            ->assertUnauthorized();

        $number = $this->actingAs($customer)->postJson(route('customer-assistant.orders.shop', $shop->id), ['order_type' => 'pickup',
            'items' => [['product_id' => $kunafa->id, 'qty' => 2]]])->assertCreated()->json('order_number');

        $order = FrontOrder::where('order_number', $number)->firstOrFail();
        $this->assertSame($customer->id, $order->user_id);
        $this->assertSame($shop->id, $order->shop_id);
        $this->assertEquals(140, (float) $order->total);
    }

    public function test_storefronts_carry_the_robot_button_and_fullas_basket(): void
    {
        $shop = $this->shop('sweets');
        $this->product($shop, 'كنافة', 70);
        $customer = User::factory()->create(['role' => 'customer', 'is_active' => true]);
        $this->actingAs($customer)->get($shop->publicUrl())->assertOk()
            ->assertSee('id="ozSaTalk"', false)->assertSee('id="ozSaBasket"', false)->assertSee('ozFullaBasket', false)->assertSee('id="ozFly"', false);
    }
    public function test_other_requests_on_the_page_do_not_use_up_fullas_questions(): void
    {
        $customer = User::factory()->create(['role' => 'customer', 'is_active' => true]);
        Http::fake(['api.anthropic.com/*' => Http::response($this->reply([['type' => 'text', 'text' => 'أهلين']], 'end_turn'))]);
        // A restaurant page asks for its hearts many times; that has its own counter now.
        for ($i = 0; $i < 30; $i++) {
            $this->actingAs($customer)->getJson(route('product-likes.state'))->assertOk();
        }
        $this->actingAs($customer)->postJson(route('customer-assistant.send'), ['message' => 'شو في عروض؟'])->assertOk();
    }

    public function test_the_robot_opens_the_product_asked_for_without_being_told_show_me(): void
    {
        $shop = $this->shop('sweets');
        $kunafa = $this->product($shop, 'كنافة نابلسية', 70);
        $cake = $this->product($shop, 'كيك شوكولاتة', 120);
        $customer = User::factory()->create(['role' => 'customer', 'is_active' => true]);
        $search = fn () => $this->reply([['type' => 'tool_use', 'id' => 't1', 'name' => 'search_products', 'input' => ['query' => 'كنافة']]], 'tool_use');
        $say = fn (string $text) => $this->reply([['type' => 'text', 'text' => $text]], 'end_turn');
        Http::fake(['api.anthropic.com/*' => Http::sequence()
            ->push($search())->push($say('في كنافة نابلسية بـ70 شيكل'))           // website
            ->push($search())->push($say('في كنافة نابلسية بـ70 شيكل'))           // app
            ->push($this->reply([['type' => 'tool_use', 'id' => 't1', 'name' => 'show_products', 'input' => ['product_ids' => [$cake->id, $kunafa->id]]]], 'tool_use'))
            ->push($say('كيك أو كنافة'))
            ->push($this->reply([['type' => 'tool_use', 'id' => 't1', 'name' => 'propose_basket', 'input' => ['items' => [['product_id' => $kunafa->id, 'qty' => 1]]]]], 'tool_use'))
            ->push($say('ضفتها'))
            ->push($search())->push($say('في كنافة'))]);

        // She looks it up and just answers: the page opens anyway, on the website and in the app.
        foreach (['web', 'app'] as $surface) {
            $this->actingAs($customer)->postJson(route('customer-assistant.send'), ['message' => 'بدي كنافة', 'via' => 'robot', 'surface' => $surface])
                ->assertOk()->assertJsonPath('message.open.page', 'product')->assertJsonPath('message.open.id', $kunafa->id);
        }
        // Several shown: the first (her best pick) opens.
        $this->actingAs($customer)->postJson(route('customer-assistant.send'), ['message' => 'شو عندكم حلو؟', 'via' => 'robot', 'surface' => 'web'])
            ->assertOk()->assertJsonPath('message.open.id', $cake->id);
        // Adding to the basket or a plain chat (not the robot) doesn't jump to a page.
        $this->actingAs($customer)->postJson(route('customer-assistant.send'), ['message' => 'ضيفلي كنافة', 'via' => 'robot', 'surface' => 'web'])
            ->assertOk()->assertJsonPath('message.open', null);
        $this->actingAs($customer)->postJson(route('customer-assistant.send'), ['message' => 'في كنافة؟'])
            ->assertOk()->assertJsonPath('message.open', null);
    }
}
