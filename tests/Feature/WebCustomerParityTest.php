<?php

namespace Tests\Feature;

use App\Models\{Category, FrontOrder, Product, ProductLike, SalonAppointment, Shop, ShopFollow, ShopReview, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** What the app's customer has (my orders, rate, order again, favourites, followed shops, bookings, invite) is on the website too. */
class WebCustomerParityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['services.invites.points' => 50]);
    }

    private function shop(string $type = 'sweets', string $name = 'حلويات الديمو'): Shop
    {
        $owner = User::factory()->create(['role' => 'shop_owner', 'is_active' => true]);

        return Shop::create(['user_id' => $owner->id, 'name' => $name, 'slug' => $type.'-'.uniqid(), 'catalog_type' => $type,
            'is_active' => true, 'is_accepting_orders' => true]);
    }

    private function product(Shop $shop, string $name, float $price): Product
    {
        $category = Category::firstOrCreate(['shop_id' => $shop->id, 'slug' => 'c-'.$shop->id], ['name' => 'Main', 'is_active' => true]);

        return Product::create(['shop_id' => $shop->id, 'category_id' => $category->id, 'name' => $name, 'slug' => 'p-'.uniqid(), 'price' => $price, 'is_active' => true]);
    }

    private function order(Shop $shop, User $customer, string $status, array $items = [], string $number = null): FrontOrder
    {
        return FrontOrder::create(['shop_id' => $shop->id, 'user_id' => $customer->id, 'order_number' => $number ?? 'W-'.uniqid(), 'customer_name' => $customer->name,
            'customer_phone' => '0599000111', 'subtotal' => 140, 'total' => 140, 'status' => $status, 'items' => $items]);
    }

    private function customer(): User
    {
        return User::factory()->create(['role' => 'customer', 'is_active' => true, 'name' => 'رنا']);
    }

    public function test_the_account_shows_my_orders_favourites_followed_shops_bookings_and_invite(): void
    {
        $shop = $this->shop();
        $kunafa = $this->product($shop, 'كنافة نابلسية', 70);
        $customer = $this->customer();
        $delivered = $this->order($shop, $customer, 'delivered', [['product_id' => $kunafa->id, 'name' => 'كنافة نابلسية', 'qty' => 2, 'price' => 70]], 'W-DONE');
        $this->order($shop, $customer, 'preparing', [], 'W-OPEN');
        $this->order($shop, $this->customer(), 'new', [], 'W-OTHER'); // someone else's
        ProductLike::create(['user_id' => $customer->id, 'product_id' => $kunafa->id]);
        $followed = $this->shop('clothing', 'ستايل للملابس');
        ShopFollow::create(['user_id' => $customer->id, 'shop_id' => $followed->id]);
        $salon = $this->shop('salon', 'صالون رنا');
        SalonAppointment::create(['shop_id' => $salon->id, 'user_id' => $customer->id, 'service' => 'قص شعر', 'appointment_at' => now()->addDay(),
            'slot_key' => 'k1', 'customer_name' => 'رنا', 'customer_phone' => '0599000000', 'status' => 'new']);

        $this->actingAs($customer)->get(route('community.account', ['tab' => 'orders']))->assertOk()
            ->assertSee('data-hub-tab="orders"', false)->assertSee('data-hub-tab="likes"', false)
            ->assertSee('W-DONE')->assertSee('W-OPEN')->assertDontSee('W-OTHER')
            ->assertSee('تم التسليم')->assertSee('قيد التحضير')
            ->assertSee(route('community.orders.reorder', $delivered), false)
            ->assertSee(route('community.orders.review', $delivered), false)
            ->assertSee('قص شعر')
            ->assertSee('كنافة نابلسية')->assertSee(route('share.product', $kunafa), false)
            ->assertSee('ستايل للملابس')->assertSee(route('community.shops.follow', $followed->id), false)
            ->assertSee('id="invite"', false)->assertSee($customer->fresh()->invite_code);

        // Once rated, the form is gone and the stars show instead.
        ShopReview::create(['shop_id' => $shop->id, 'user_id' => $customer->id, 'front_order_id' => $delivered->id, 'rating' => 4]);
        $this->actingAs($customer)->get(route('community.account', ['tab' => 'orders']))->assertOk()
            ->assertDontSee(route('community.orders.review', $delivered), false)->assertSee('★★★★');
    }

    public function test_a_delivered_order_is_rated_once_from_the_website_and_only_by_its_customer(): void
    {
        $shop = $this->shop();
        $customer = $this->customer();
        $delivered = $this->order($shop, $customer, 'delivered');
        $open = $this->order($shop, $customer, 'preparing');

        $this->postJson(route('community.orders.review', $delivered), ['rating' => 5])->assertUnauthorized();
        $this->actingAs($this->customer())->postJson(route('community.orders.review', $delivered), ['rating' => 5])->assertNotFound();
        $this->actingAs($customer)->postJson(route('community.orders.review', $open), ['rating' => 5])->assertStatus(422);
        $this->actingAs($customer)->postJson(route('community.orders.review', $delivered), ['rating' => 9])->assertUnprocessable();

        $this->actingAs($customer)->postJson(route('community.orders.review', $delivered), ['rating' => 5, 'comment' => ' طيبة كتير '])
            ->assertCreated()->assertJsonPath('message', 'شكراً على تقييمك 🙏');
        $this->assertDatabaseHas('shop_reviews', ['front_order_id' => $delivered->id, 'rating' => 5, 'comment' => 'طيبة كتير']);
        $this->actingAs($customer)->postJson(route('community.orders.review', $delivered), ['rating' => 3])->assertStatus(422);
    }

    public function test_order_again_gives_fullas_basket_the_lines_and_the_shop_page(): void
    {
        $shop = $this->shop();
        $kunafa = $this->product($shop, 'كنافة', 70);
        $gone = $this->product($shop, 'بقلاوة', 50);
        $gone->update(['is_active' => false]);
        $customer = $this->customer();
        $order = $this->order($shop, $customer, 'delivered', [
            ['product_id' => $kunafa->id, 'name' => 'كنافة', 'qty' => 2, 'price' => 70],
            ['product_id' => $gone->id, 'name' => 'بقلاوة', 'qty' => 1, 'price' => 50],
        ]);

        $this->actingAs($this->customer())->getJson(route('community.orders.reorder', $order))->assertNotFound();
        $this->actingAs($customer)->getJson(route('community.orders.reorder', $order))->assertOk()
            ->assertJsonPath('shop.id', $shop->id)->assertJsonPath('shop.web_url', $shop->publicUrl())
            ->assertJsonPath('lines.0.product.id', $kunafa->id)->assertJsonPath('lines.0.qty', 2)
            ->assertJsonPath('skipped', ['بقلاوة']);
    }

    public function test_following_a_shops_offers_from_its_page(): void
    {
        $shop = $this->shop();
        $this->product($shop, 'كنافة', 70);
        $customer = $this->customer();

        $this->get($shop->publicUrl())->assertOk()->assertSee('id="ozShopFollow"', false)
            ->assertSee(route('community.shops.follow', $shop->id), false);
        $this->getJson(route('community.shops.follow.show', $shop->id))->assertUnauthorized();
        $this->postJson(route('community.shops.follow', $shop->id), ['follow' => true])->assertUnauthorized();

        $this->actingAs($customer)->getJson(route('community.shops.follow.show', $shop->id))->assertOk()->assertJson(['following' => false]);
        $this->actingAs($customer)->postJson(route('community.shops.follow', $shop->id), ['follow' => true])->assertOk()
            ->assertJson(['following' => true, 'followers' => 1]);
        $this->assertTrue(ShopFollow::where(['user_id' => $customer->id, 'shop_id' => $shop->id])->exists());
        $this->actingAs($customer)->postJson(route('community.shops.follow', $shop->id), ['follow' => false])->assertOk()->assertJson(['following' => false]);
    }

    public function test_a_customer_with_nothing_yet_gets_friendly_empty_tabs(): void
    {
        $this->actingAs($this->customer())->get(route('community.account', ['tab' => 'likes']))->assertOk()
            ->assertSee('اضغط ❤️ على أي منتج بيعجبك')->assertSee('لسه ما طلبت من أي محل');
    }
}
