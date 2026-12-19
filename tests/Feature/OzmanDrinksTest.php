<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Distributor;
use App\Models\FrontOrder;
use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OzmanDrinksTest extends TestCase
{
    use RefreshDatabase;

    private Shop $ozman;

    private Product $cola;

    private Distributor $distributor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ozman = Shop::create(['user_id' => User::factory()->create(['role' => 'super_admin'])->id, 'name' => 'Ozman', 'slug' => 'ozman', 'is_active' => true]);
        $category = Category::create(['shop_id' => $this->ozman->id, 'name' => 'كولا اوزمان', 'slug' => 'cola', 'is_active' => true]);
        $this->cola = Product::create([
            'shop_id' => $this->ozman->id, 'category_id' => $category->id, 'name' => 'كولا كلاسيك', 'slug' => 'cola-classic', 'price' => 3, 'is_active' => true,
            'package_price' => 2.4, 'carton_price' => 52, 'show_package_price' => true, 'show_carton_price' => true,
            // A pallet price that is not offered must not show.
            'pallet_price' => 4680, 'show_pallet_price' => false,
        ]);
        $this->distributor = Distributor::create(['shop_id' => $this->ozman->id, 'name' => 'موزع الشمال', 'phone' => '0500000001', 'address' => 'نابلس', 'is_active' => true]);
    }

    private function merchant(?Distributor $distributor = null): User
    {
        $owner = User::factory()->create(['role' => 'shop_owner', 'is_active' => true]);
        Shop::create(['user_id' => $owner->id, 'name' => 'سوبرماركت الأمل', 'slug' => 'al-amal', 'is_active' => true, 'phone' => '0590000000', 'distributor_id' => $distributor?->id]);

        return $owner;
    }

    public function test_a_visitor_sees_the_drinks_and_the_distributors_but_no_wholesale_price(): void
    {
        $page = $this->get(route('ozman.drinks'))->assertOk();

        $page->assertSee('كولا كلاسيك')->assertSee('موزع الشمال');
        $page->assertSee('أسعار الجملة لأصحاب المحلات بس');
        // Sold by pack and carton; the hidden pallet is not listed, and no price leaves the server.
        $page->assertSee('العبوة · الكرتونة')->assertDontSee('المشطاح ·')->assertDontSee('data-price', false)->assertDontSee('<small>₪</small>', false)->assertDontSee('4,680');
        $page->assertSee(route('merchant.register', ['redirect' => '/ozman-drinks']), false);
    }

    public function test_a_signed_in_shop_sees_its_prices_and_can_fill_an_order(): void
    {
        $page = $this->actingAs($this->merchant($this->distributor))->get(route('ozman.drinks'))->assertOk();

        $page->assertSee('سوبرماركت الأمل')->assertSee('موزع الشمال');
        $page->assertSee('data-price="2.4"', false)->assertSee('data-price="52"', false)->assertDontSee('4680', false);
        $page->assertSee('id="dkSend"', false)->assertDontSee('أسعار الجملة لأصحاب المحلات بس');
    }

    public function test_a_shop_with_no_distributor_sees_prices_but_cannot_order(): void
    {
        $page = $this->actingAs($this->merchant())->get(route('ozman.drinks'))->assertOk();

        $page->assertSee('2.4 <small>₪</small>', false)->assertSee('محلك لسا مش مربوط بموزع فعّال')->assertDontSee('data-step', false)->assertDontSee('id="dkSend"', false);
    }

    public function test_the_admin_previews_the_prices_without_an_order_form(): void
    {
        $page = $this->actingAs($this->ozman->user)->get(route('ozman.drinks'))->assertOk();

        $page->assertSee('معاينة المدير')->assertSee('2.4')->assertDontSee('id="dkSend"', false);
    }

    public function test_the_server_counts_the_basket_for_a_shop_only(): void
    {
        $items = ['items' => [['product_id' => $this->cola->id, 'unit_key' => 'carton', 'qty' => 2], ['product_id' => $this->cola->id, 'unit_key' => 'package', 'qty' => 1]]];

        $this->postJson(route('ozman.drinks.quote'), $items)->assertForbidden();
        $this->actingAs($this->merchant($this->distributor))->postJson(route('ozman.drinks.quote'), $items)
            ->assertOk()->assertJsonPath('total', 106.4)->assertJsonCount(2, 'lines');

        // A unit that is not offered, and a product of another shop, are refused.
        $this->postJson(route('ozman.drinks.quote'), ['items' => [['product_id' => $this->cola->id, 'unit_key' => 'pallet', 'qty' => 1]]])->assertStatus(422);
        $other = Shop::create(['user_id' => User::factory()->create()->id, 'name' => 'محل آخر', 'slug' => 'other', 'is_active' => true]);
        $otherCategory = Category::create(['shop_id' => $other->id, 'name' => 'قسم', 'slug' => 'other-cat', 'is_active' => true]);
        $foreign = Product::create(['shop_id' => $other->id, 'category_id' => $otherCategory->id, 'name' => 'غريب', 'slug' => 'foreign', 'price' => 5, 'is_active' => true, 'package_price' => 5, 'show_package_price' => true]);
        $this->postJson(route('ozman.drinks.quote'), ['items' => [['product_id' => $foreign->id, 'unit_key' => 'package', 'qty' => 1]]])->assertStatus(422);
    }

    public function test_a_shops_order_from_the_page_goes_to_its_distributor_at_the_servers_prices(): void
    {
        $this->actingAs($this->merchant($this->distributor))->postJson(route('front-orders.store'), [
            'items' => [['product_id' => $this->cola->id, 'unit_key' => 'carton', 'qty' => 3]],
            'order_channel' => 'whatsapp', 'visitor_type' => 'merchant',
            // A made-up total is ignored.
            'total' => 1,
        ])->assertOk()->assertJsonPath('total', 156);

        $order = FrontOrder::query()->latest('id')->firstOrFail();
        $this->assertSame($this->distributor->id, (int) $order->distributor_id);
        $this->assertSame('سوبرماركت الأمل', $order->customer_name);
        $this->assertEquals(156.0, (float) $order->total);
    }

    public function test_there_is_no_page_without_an_active_ozman_shop(): void
    {
        $this->ozman->update(['is_active' => false]);

        $this->get(route('ozman.drinks'))->assertNotFound();
    }

    public function test_the_demo_command_fills_an_empty_ozman_shop_and_leaves_real_drinks_alone(): void
    {
        Storage::fake('public');
        // Real drinks are here already: nothing is added.
        $this->artisan('ozman:demo-drinks')->assertSuccessful();
        $this->assertSame(1, $this->ozman->products()->count());

        $this->cola->delete();
        $this->artisan('ozman:demo-drinks')->assertSuccessful();
        $this->assertSame(6, $this->ozman->products()->count());
        $this->assertSame(2, $this->ozman->categories()->count());
        // Again: the same six, not twelve.
        $this->artisan('ozman:demo-drinks')->assertSuccessful();
        $this->assertSame(6, $this->ozman->products()->count());
        $this->get(route('ozman.drinks'))->assertOk()->assertSee('كولا أوزمان كلاسيك 330 مل');
    }
}
