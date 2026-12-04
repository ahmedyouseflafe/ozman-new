<?php

namespace Tests\Feature;

use App\Models\{Category, FrontOrder, MarketListing, Product, ProductLike, PromoterProfile, RealEstateProperty, Shop, ShopFollow, ShopReview, User};
use App\Services\Assistant\CustomerAssistantTools;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\{Http, Storage};
use Tests\TestCase;

/** Fulla knows the whole site: a shop is open when its page says so, and she reaches favourites, follows, reviews, invites, the free market, real estate and promoters. */
class AssistantSiteAbilitiesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['services.anthropic.key' => 'test-key', 'services.anthropic.customer_assistant.enabled' => true,
            'services.anthropic.customer_assistant.daily_limit' => 40, 'services.anthropic.customer_assistant.site_daily_limit' => 3000,
            'services.azure_speech.key' => null, 'services.gemini_tts.key' => null, 'services.invites.points' => 50]);
    }

    private function shop(string $type = 'restaurant', array $extra = []): Shop
    {
        $owner = User::factory()->create(['role' => 'shop_owner', 'is_active' => true]);

        return Shop::create(['user_id' => $owner->id, 'name' => 'Ghost '.$type, 'slug' => $type.'-'.uniqid(), 'catalog_type' => $type, 'is_active' => true, ...$extra]);
    }

    private function product(Shop $shop, string $name, float $price): Product
    {
        $category = Category::firstOrCreate(['shop_id' => $shop->id, 'slug' => 'c-'.$shop->id], ['name' => 'Main', 'is_active' => true]);

        return Product::create(['shop_id' => $shop->id, 'category_id' => $category->id, 'name' => $name, 'slug' => 'p-'.uniqid(), 'price' => $price, 'is_active' => true]);
    }

    private function customer(): User
    {
        return User::factory()->create(['role' => 'customer', 'is_active' => true]);
    }

    private function tool(string $name, array $input = [], ?User $user = null, string $surface = 'app', ?array &$cards = null): array
    {
        $cards ??= [];
        $tools = app(CustomerAssistantTools::class);
        $tools->surface = $surface;
        $tools->robot = true;

        return $tools->run($name, $input, $user, $cards);
    }

    public function test_a_shop_is_open_when_its_page_says_open_whatever_hours_it_wrote(): void
    {
        $this->travelTo(now('Asia/Hebron')->setTime(18, 55));
        // Like the live "Ghost" restaurant: hours written as 00:00–12:00, but it is open and taking orders.
        $ghost = $this->shop('restaurant', ['open_time' => '00:00', 'close_time' => '12:00', 'is_accepting_orders' => true]);
        $closed = $this->shop('sweets', ['open_time' => '00:00', 'close_time' => '23:59', 'is_accepting_orders' => false]);

        $this->assertTrue($this->tool('shop_details', ['shop_id' => $ghost->id])['open_now']);
        $this->assertFalse($this->tool('shop_details', ['shop_id' => $closed->id])['open_now']);
        $this->assertSame('00:00–12:00', $this->tool('shop_details', ['shop_id' => $ghost->id])['written_hours']);
        $this->assertSame([$ghost->id], collect($this->tool('search_shops', ['open_now' => true])['shops'] ?? [])->pluck('id')->all());
    }

    public function test_the_prompt_says_open_now_is_the_shops_switch_and_knows_how_ozman_works(): void
    {
        Http::fake(['api.anthropic.com/*' => Http::response(['content' => [['type' => 'text', 'text' => 'أهلين']], 'stop_reason' => 'end_turn', 'usage' => ['input_tokens' => 5, 'output_tokens' => 5]])]);
        $this->actingAs($this->customer())->postJson(route('customer-assistant.send'), ['message' => 'كيف بصير مروّج؟', 'via' => 'robot', 'surface' => 'web'])->assertOk();

        Http::assertSent(function (HttpRequest $request) {
            $system = $request->data()['system'];
            $tools = collect($request->data()['tools'])->pluck('name');
            $open = collect($request->data()['tools'])->firstWhere('name', 'open_page');

            return str_contains($system, 'Whether a shop is open now is ONLY')
                && str_contains($system, 'apply to become one') && str_contains($system, 'free market')
                && $tools->contains('my_favourites') && $tools->contains('follow_shop') && $tools->contains('rate_order')
                && $tools->contains('search_market') && $tools->contains('search_properties') && $tools->contains('my_invite')
                && in_array('favourites', $open['input_schema']['properties']['page']['enum'], true);
        });
    }

    public function test_favourites_follow_and_invite(): void
    {
        $shop = $this->shop('sweets');
        $kunafa = $this->product($shop, 'كنافة', 70);
        $customer = $this->customer();
        ProductLike::create(['user_id' => $customer->id, 'product_id' => $kunafa->id]);

        $this->assertSame(['error' => 'The customer is not signed in. Ask them to sign in to see their orders, points or bookings.'], $this->tool('my_favourites'));
        $this->assertSame('كنافة', $this->tool('my_favourites', [], $customer)['liked_products'][0]['name']);

        $this->assertTrue($this->tool('follow_shop', ['shop_id' => $shop->id, 'follow' => true], $customer)['following']);
        $this->assertTrue(ShopFollow::where(['user_id' => $customer->id, 'shop_id' => $shop->id])->exists());
        $this->assertSame($shop->id, $this->tool('my_favourites', [], $customer)['followed_shops'][0]['id']);
        $this->tool('follow_shop', ['shop_id' => $shop->id, 'follow' => false], $customer);
        $this->assertFalse(ShopFollow::where(['user_id' => $customer->id, 'shop_id' => $shop->id])->exists());

        $invite = $this->tool('my_invite', [], $customer);
        $this->assertTrue($invite['enabled']);
        $this->assertSame(route('invite.open', $customer->fresh()->invite_code), $invite['link']);
    }

    public function test_reviews_are_read_and_a_delivered_order_is_rated_only_with_the_customers_stars(): void
    {
        $shop = $this->shop('sweets');
        $customer = $this->customer();
        $order = FrontOrder::create(['shop_id' => $shop->id, 'user_id' => $customer->id, 'order_number' => 'R-77', 'customer_name' => 'x',
            'customer_phone' => '0599000111', 'subtotal' => 30, 'total' => 30, 'status' => 'delivered']);
        $open = FrontOrder::create(['shop_id' => $shop->id, 'user_id' => $customer->id, 'order_number' => 'R-78', 'customer_name' => 'x',
            'customer_phone' => '0599000111', 'subtotal' => 30, 'total' => 30, 'status' => 'preparing']);
        $someoneElse = FrontOrder::create(['shop_id' => $shop->id, 'user_id' => $this->customer()->id, 'order_number' => 'R-79', 'customer_name' => 'y',
            'customer_phone' => '0599000112', 'subtotal' => 30, 'total' => 30, 'status' => 'delivered']);

        $this->assertArrayHasKey('error', $this->tool('rate_order', ['order_number' => 'R-77', 'rating' => 5, 'customer_gave_rating' => false], $customer));
        $this->assertArrayHasKey('error', $this->tool('rate_order', ['order_number' => 'R-78', 'rating' => 5, 'customer_gave_rating' => true], $customer));
        $this->assertArrayHasKey('error', $this->tool('rate_order', ['order_number' => 'R-79', 'rating' => 5, 'customer_gave_rating' => true], $customer));
        $this->assertTrue($this->tool('rate_order', ['order_number' => 'R-77', 'rating' => 4, 'comment' => 'طيبة', 'customer_gave_rating' => true], $customer)['saved']);
        $this->assertArrayHasKey('error', $this->tool('rate_order', ['order_number' => 'R-77', 'rating' => 5, 'customer_gave_rating' => true], $customer));
        $this->assertDatabaseHas('shop_reviews', ['front_order_id' => $order->id, 'rating' => 4, 'comment' => 'طيبة']);
        $this->assertSame(0, ShopReview::whereIn('front_order_id', [$open->id, $someoneElse->id])->count());

        $reviews = $this->tool('shop_reviews', ['shop_id' => $shop->id]);
        $this->assertSame([4.0, 1, 'طيبة'], [(float) $reviews['average'], $reviews['count'], $reviews['latest'][0]['comment']]);
    }

    public function test_free_market_real_estate_and_promoters_are_searchable_and_open_on_the_website(): void
    {
        $seller = $this->customer();
        $bike = MarketListing::create(['user_id' => $seller->id, 'title' => 'بسكليت أطفال', 'description' => 'نظيف', 'category' => 'kids', 'condition' => 'used', 'price' => 150, 'city' => 'الخليل',
            'quantity' => 1, 'status' => MarketListing::ACTIVE]);
        MarketListing::create(['user_id' => $seller->id, 'title' => 'بسكليت مباع', 'category' => 'kids', 'condition' => 'used', 'city' => 'الخليل', 'description' => 'x', 'price' => 100, 'quantity' => 1, 'status' => MarketListing::SOLD]);
        $company = $this->shop('real_estate');
        $flat = RealEstateProperty::create(['shop_id' => $company->id, 'slug' => 'flat-'.uniqid(), 'reference' => 'RE-1', 'purpose' => 'rent', 'property_type' => 'apartment',
            'title' => 'شقة 3 غرف', 'price' => 2500, 'currency' => 'ILS', 'city' => 'الخليل', 'rooms' => 3, 'status' => 'published', 'published_at' => now()]);
        $promoter = User::factory()->create(['role' => 'promoter', 'is_active' => true]);
        PromoterProfile::create(['user_id' => $promoter->id, 'slug' => 'foodie', 'display_name' => 'سامي الأكيل', 'bio' => 'بحكي عن المطاعم', 'is_active' => true]);

        $this->assertSame([$bike->id], collect($this->tool('search_market', ['query' => 'بسكليت'])['items'])->pluck('id')->all());
        $this->assertSame([$flat->id], collect($this->tool('search_properties', ['purpose' => 'rent', 'city' => 'الخليل', 'min_rooms' => 2])['properties'])->pluck('id')->all());
        $this->assertSame([], $this->tool('search_properties', ['purpose' => 'sale'])['properties']);
        $this->assertSame('سامي الأكيل', $this->tool('search_promoters', ['query' => 'مطاعم'])['promoters'][0]['name']);

        // Website pages open at the right address; the app keeps its own five pages.
        $pages = ['market_item' => [$bike->id, route('market.show', $bike->id)], 'property' => [$flat->id, $flat->publicUrl()],
            'favourites' => [null, route('community.account', ['tab' => 'likes'])], 'orders' => [null, route('community.account', ['tab' => 'orders'])],
            'shop_reviews' => [$company->id, route('shop.reviews', $company)], 'business' => [null, route('business')], 'sell' => [null, route('market.create')]];
        foreach ($pages as $page => [$id, $url]) {
            $cards = [];
            $this->tool('open_page', array_filter(['page' => $page, 'id' => $id]), $seller, 'web', $cards);
            $this->assertSame($url, CustomerAssistantTools::cardsFor($cards)['open']['url'], $page);
        }
        $this->assertArrayHasKey('error', $this->tool('open_page', ['page' => 'favourites'], $seller, 'app'));
    }

    public function test_she_knows_how_many_points_a_shop_gives(): void
    {
        app(\App\Services\LoyaltyPoints::class)->saveSettings(true, 100, 10);
        $shop = $this->shop('sweets');
        $points = $this->tool('shop_details', ['shop_id' => $shop->id])['loyalty_points'];
        $this->assertTrue($points['earns']);
        $this->assertStringContainsString('10 points for every full 100 ₪', $points['rule']);
        $shop->update(['loyalty_enabled' => false]);
        $this->assertFalse($this->tool('shop_details', ['shop_id' => $shop->id])['loyalty_points']['earns']);

        Http::fake(['api.anthropic.com/*' => Http::response(['content' => [['type' => 'text', 'text' => 'أهلين']], 'stop_reason' => 'end_turn', 'usage' => ['input_tokens' => 5, 'output_tokens' => 5]])]);
        $this->actingAs($this->customer())->postJson(route('customer-assistant.send'), ['message' => 'لو اشتريت بـ250 شو بكسب نقاط؟'])->assertOk();
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->data()['system'], '10 points for every full 100 ₪; e.g. a 250 ₪ order earns
    20 points'));
    }
}
