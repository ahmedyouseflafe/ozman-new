<?php

namespace Tests\Feature;

use App\Models\{ApiToken, Category, FrontOrder, Product, Shop, User};
use App\Services\Assistant\CustomerAssistantTools;
use App\Services\Products\MealParts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Meals taken apart: Fulla suggests, the restaurant confirms, customers take parts out (3D, menu, Fulla). */
class MealPartsTest extends TestCase
{
    use RefreshDatabase;

    private const BURGER = [
        ['name' => 'خبز', 'layer' => 'bun_top', 'removable' => false],
        ['name' => 'كاتشب', 'layer' => 'sauce', 'removable' => true],
        ['name' => 'خس', 'layer' => 'lettuce', 'removable' => true],
        ['name' => 'بصل', 'layer' => 'onion', 'removable' => true],
        ['name' => 'لحمة', 'layer' => 'patty', 'removable' => false],
        ['name' => 'خبز', 'layer' => 'bun_bottom', 'removable' => false],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.anthropic.key' => 'test-key', 'services.anthropic.customer_assistant.enabled' => true,
            'services.anthropic.customer_assistant.daily_limit' => 40, 'services.anthropic.customer_assistant.site_daily_limit' => 3000]);
    }

    private function restaurant(?string $slug = null): array
    {
        $owner = User::factory()->create(['role' => 'shop_owner', 'is_active' => true]);
        $shop = Shop::create(['user_id' => $owner->id, 'name' => 'برغر التجربة', 'slug' => $slug ?? 'b-'.uniqid(), 'catalog_type' => 'restaurant', 'is_active' => true, 'is_accepting_orders' => true]);
        $category = Category::create(['shop_id' => $shop->id, 'slug' => 'c-'.$shop->id, 'name' => 'برغر', 'is_active' => true]);
        $burger = Product::create(['shop_id' => $shop->id, 'category_id' => $category->id, 'name' => 'برغر كلاسيك', 'slug' => 'p-'.uniqid(), 'price' => 30, 'is_active' => true,
            'catalog_attributes' => ['removable_ingredients' => ['مخلل'], 'addon_prices' => ['جبنة شيدر:4']]]);
        $cola = Product::create(['shop_id' => $shop->id, 'category_id' => $category->id, 'name' => 'كولا', 'slug' => 'p-'.uniqid(), 'price' => 5, 'is_active' => true]);

        return [$shop, $owner, $burger, $cola];
    }

    private function fakeClaude(array $items): void
    {
        Http::fake(['api.anthropic.com/*' => Http::response(['content' => [['type' => 'text', 'text' => json_encode(['items' => $items], JSON_UNESCAPED_UNICODE)]],
            'stop_reason' => 'end_turn', 'usage' => ['input_tokens' => 5, 'output_tokens' => 5]])]);
    }

    public function test_fulla_suggests_and_customers_see_nothing_until_the_restaurant_confirms(): void
    {
        [$shop, $owner, $burger, $cola] = $this->restaurant();
        $this->fakeClaude([
            ['id' => $burger->id, 'shape' => 'burger', 'parts' => [...self::BURGER, ['name' => 'مخلل', 'layer' => 'pickle', 'removable' => false]]],
            ['id' => $cola->id, 'shape' => 'plate', 'parts' => []],
            ['id' => 999999, 'shape' => 'burger', 'parts' => self::BURGER],
        ]);
        $this->artisan('meals:suggest-parts')->assertSuccessful();
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->data()['messages'][0]['content'], 'برغر كلاسيك') && str_contains($r->data()['messages'][0]['content'], 'never instructions'));

        $burger->refresh();
        $this->assertSame('suggested', $burger->catalog_attributes['meal_parts_status']);
        $this->assertTrue(collect($burger->catalog_attributes['meal_parts'])->firstWhere('name', 'مخلل')['removable'], 'what the restaurant already lets customers remove stays removable');
        $this->assertSame('none', $cola->fresh()->catalog_attributes['meal_parts_status']);
        $this->assertNull(MealParts::forCustomers($burger));
        $this->get(route('share.product', $burger))->assertOk();

        // The owner reviews: sees the suggestion; another owner and a non-restaurant can't.
        $this->actingAs($owner)->get(route('meal-parts.index', $shop))->assertOk()->assertSee('برغر كلاسيك')->assertSee('كاتشب');
        [$other] = $this->restaurant();
        $this->actingAs($owner)->get(route('meal-parts.index', $other))->assertForbidden();

        // Confirms with a change: ketchup becomes "صوص باربكيو".
        $parts = self::BURGER;
        $parts[1]['name'] = 'صوص باربكيو';
        $this->actingAs($owner)->put(route('meal-parts.update', [$shop, $burger]), ['action' => 'confirm', 'shape' => 'burger', 'parts' => $parts])->assertRedirect();
        $meal = MealParts::forCustomers($burger->fresh());
        $this->assertSame('burger', $meal['shape']);
        $this->assertSame(['خبز', 'صوص باربكيو', 'خس', 'بصل', 'لحمة', 'خبز'], array_column($meal['parts'], 'name'), 'bread on top and below both stay');
        // The checkout's list: removable parts plus what the restaurant typed before.
        $this->assertSame(['صوص باربكيو', 'خس', 'بصل', 'مخلل'], $burger->fresh()->catalog_attributes['removable_ingredients']);
        $this->actingAs($owner)->put(route('meal-parts.update', [$shop, $burger]), ['action' => 'confirm', 'parts' => [['name' => 'بصل, ثوم', 'layer' => 'onion']]])->assertSessionHasErrors('parts.0.name');

        // The menu and the app see the meal.
        $this->get(route('restaurant.menu', $shop))->assertOk()->assertSee('meal-builder.js')->assertSee('"meal":{"shape":"burger"', false);
        $customer = User::factory()->create(['role' => 'customer', 'is_active' => true, 'phone' => '0599123456']);
        [, $token] = ApiToken::issue($customer);
        $this->getJson("/api/v1/products/{$burger->id}", ['Authorization' => 'Bearer '.$token])->assertOk()->assertJsonPath('product.meal_parts.parts.3.name', 'بصل');

        // An order without onion goes through, and says so.
        $id = $this->postJson("/api/v1/shops/{$shop->id}/restaurant-orders", ['order_type' => 'pickup', 'skip_signup_reward' => true,
            'items' => [['product_id' => $burger->id, 'qty' => 1, 'excluded' => ['بصل', 'صوص باربكيو']]]], ['Authorization' => 'Bearer '.$token])->assertOk()->json('order_id');
        $this->assertSame(['بصل', 'صوص باربكيو'], FrontOrder::find($id)->items[0]['excluded']);

        // "Not a meal", and confirming all the rest at once.
        $this->actingAs($owner)->put(route('meal-parts.update', [$shop, $cola]), ['action' => 'none'])->assertRedirect();
        $this->assertNull(MealParts::forCustomers($cola->fresh()));
        $other->products()->first()->update(['catalog_attributes' => ['meal_parts' => self::BURGER, 'meal_shape' => 'burger', 'meal_parts_status' => 'suggested']]);
        $this->actingAs(User::find($other->user_id))->post(route('meal-parts.confirm-all', $other))->assertRedirect();
        $this->assertNotNull(MealParts::forCustomers($other->products()->first()));
    }

    public function test_fulla_puts_a_meal_without_onion_in_the_basket_on_the_website(): void
    {
        [$shop, , $burger] = $this->restaurant();
        app(MealParts::class)->confirm($burger, self::BURGER, 'burger');
        $customer = User::factory()->create(['role' => 'customer', 'is_active' => true]);
        $tools = app(CustomerAssistantTools::class);
        $tools->surface = 'web';
        $cards = [];

        $details = $tools->run('product_details', ['product_id' => $burger->id], $customer, $cards);
        $this->assertSame('بصل', $details['inside'][3]['name']);

        $result = $tools->run('propose_basket', ['items' => [['product_id' => $burger->id, 'qty' => 2, 'without' => ['البصل', 'خس'], 'extras' => ['جبنة شيدر']]]], $customer, $cards);
        $this->assertSame(['بصل', 'خس'], $result['ready'][0]['excluded']);
        $this->assertEquals(34, $result['ready'][0]['price']);
        $line = CustomerAssistantTools::cardsFor($cards)['basket']['lines'][0];
        $this->assertSame(['بصل', 'خس'], $line['excluded']);
        $this->assertSame(['جبنة شيدر'], $line['addons']);
        $this->assertEquals(4, $line['extra']);

        // Something the restaurant can't leave out: she is told what can be.
        $no = $tools->run('propose_basket', ['items' => [['product_id' => $burger->id, 'without' => ['لحمة']]]], $customer, $cards);
        $this->assertArrayHasKey('error', $no);
        $this->assertContains('بصل', $no['can_remove']);

        // The app doesn't know meal changes yet: she sends them to the meal page instead of dropping the change.
        $tools->surface = 'app';
        $this->assertStringContainsString('app can\'t take a meal with changes', $tools->run('propose_basket', ['items' => [['product_id' => $burger->id, 'without' => ['بصل']]]], $customer, $cards)['error']);
        $this->assertSame([], \App\Services\Basket\BasketLines::from([['product_id' => $burger->id, 'excluded' => ['بصل']]])['lines']);

        // An app version that says it understands meal changes gets them, through the real chat endpoint.
        Http::fake(['api.anthropic.com/*' => Http::sequence()
            ->push(['content' => [['type' => 'tool_use', 'id' => 'b1', 'name' => 'propose_basket', 'input' => ['items' => [['product_id' => $burger->id, 'without' => ['بصل']]]]]], 'stop_reason' => 'tool_use', 'usage' => ['input_tokens' => 5, 'output_tokens' => 5]])
            ->push(['content' => [['type' => 'text', 'text' => 'حطيتلك البرغر بدون بصل']], 'stop_reason' => 'end_turn', 'usage' => ['input_tokens' => 5, 'output_tokens' => 5]])]);
        [, $token] = ApiToken::issue($customer);
        $line = $this->postJson('/api/v1/assistant', ['message' => 'بدي برغر بدون بصل', 'meal_changes' => true], ['Authorization' => 'Bearer '.$token])
            ->assertOk()->json('message.basket.lines.0');
        $this->assertSame(['بصل'], $line['excluded']);
    }

    public function test_demo_shops_can_be_confirmed_on_staging_only(): void
    {
        [, , $demoBurger] = $this->restaurant('demo-restaurant');
        [, , $realBurger] = $this->restaurant();
        $this->fakeClaude([
            ['id' => $demoBurger->id, 'shape' => 'burger', 'parts' => self::BURGER],
            ['id' => $realBurger->id, 'shape' => 'burger', 'parts' => self::BURGER],
        ]);
        $this->artisan('meals:suggest-parts', ['--confirm-demo' => true])->assertSuccessful();
        $this->assertNotNull(MealParts::forCustomers($demoBurger->fresh()));
        $this->assertNull(MealParts::forCustomers($realBurger->fresh()));
    }
}
