<?php

namespace Tests\Feature;

use App\Models\{Category, FrontOrder, Product, Shop, User};
use App\Support\DeliveryFees;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A restaurant that charges for delivery: one price in its own town, another anywhere else (config/delivery_fees.php). */
class DeliveryFeesTest extends TestCase
{
    use RefreshDatabase;

    private function restaurant(string $slug): array
    {
        $owner = User::create(['name' => 'Owner', 'email' => "$slug@restaurant.test", 'password' => 'password', 'role' => 'shop_owner', 'is_active' => true]);
        $shop = Shop::create(['user_id' => $owner->id, 'name' => "Restaurant $slug", 'slug' => $slug, 'catalog_type' => 'restaurant', 'is_active' => true, 'is_accepting_orders' => true, 'city' => 'المغار']);
        $category = Category::create(['shop_id' => $shop->id, 'name' => 'وجبات', 'slug' => "meals-$slug", 'is_active' => true]);
        $product = Product::create(['shop_id' => $shop->id, 'category_id' => $category->id, 'name' => 'ماكي', 'slug' => "maki-$slug", 'price' => 40, 'quantity' => 50, 'is_active' => true]);

        return [$shop, $product];
    }

    private function order(Shop $shop, Product $product, array $extra)
    {
        return $this->postJson(route('restaurant.orders.store', $shop), $extra + [
            'customer_name' => 'زبون', 'customer_phone' => '0599000111', 'items' => [['product_id' => $product->id, 'qty' => 2]],
        ]);
    }

    public function test_delivery_is_charged_by_where_it_goes_and_pickup_is_not(): void
    {
        config(['delivery_fees.fee-shop' => ['town' => ['ar' => 'المغار', 'he' => 'מגאר', 'en' => 'Maghar'], 'local' => 20, 'far' => 35]]);
        [$shop, $product] = $this->restaurant('fee-shop');

        $local = $this->order($shop, $product, ['order_type' => 'delivery', 'customer_address' => 'الحارة الشرقية', 'delivery_zone' => 'local'])->assertOk();
        $this->assertSame(100.0, (float) $local->json('total'));
        $this->assertSame(20.0, (float) $local->json('delivery_fee'));
        $order = FrontOrder::findOrFail($local->json('order_id'));
        $this->assertSame(['80.00', '100.00', 20.0, 'local'], [$order->subtotal, $order->total, $order->delivery_fee, $order->delivery_zone]);

        $far = $this->order($shop, $product, ['order_type' => 'delivery', 'customer_address' => 'الرامة', 'delivery_zone' => 'far'])->assertOk();
        $this->assertSame(115.0, (float) $far->json('total'));

        $pickup = $this->order($shop, $product, ['order_type' => 'pickup', 'delivery_zone' => 'far'])->assertOk();
        $this->assertSame(80.0, (float) $pickup->json('total'));
        $this->assertSame(0.0, FrontOrder::findOrFail($pickup->json('order_id'))->delivery_fee);

        $this->order($shop, $product, ['order_type' => 'delivery', 'customer_address' => 'x', 'delivery_zone' => 'moon'])->assertStatus(422);

        // The restaurant reads the charge with the order, and on WhatsApp.
        $this->actingAs(User::find($shop->user_id))->get(route('restaurant.orders.show', [$shop, $order]))->assertOk()->assertSee('داخل المغار')->assertSee('+20.00');
        $this->assertStringContainsString('التوصيل (داخل المغار): 20.00', urldecode((string) app(\App\Http\Controllers\RestaurantController::class)->restaurantWhatsappUrl($shop->forceFill(['whatsapp' => '0524220216']), $order)));
    }

    public function test_an_app_that_does_not_ask_yet_is_read_from_the_written_address(): void
    {
        config(['delivery_fees.fee-shop' => ['town' => ['ar' => 'المغار', 'he' => 'מגאר', 'en' => 'Maghar'], 'local' => 20, 'far' => 35]]);
        [$shop, $product] = $this->restaurant('fee-shop');

        $this->assertSame(100.0, (float) $this->order($shop, $product, ['order_type' => 'delivery', 'customer_address' => 'مغار، شارع الجمشي 18'])->json('total'));
        $this->assertSame(100.0, (float) $this->order($shop, $product, ['order_type' => 'delivery', 'customer_address' => 'Maghar main road'])->json('total'));
        $this->assertSame(115.0, (float) $this->order($shop, $product, ['order_type' => 'delivery', 'customer_address' => 'طمرة، الحي الغربي'])->json('total'));
    }

    public function test_only_the_restaurants_that_charge_show_and_take_a_fee(): void
    {
        // The live setting: Bankai Sushi in المغار, 20 in town and 35 outside it.
        $this->assertSame(['town' => 'المغار', 'local' => 20.0, 'far' => 35.0], DeliveryFees::for(new Shop(['slug' => 'bankai-sushi']), 'ar'));
        $this->assertSame('خارج المغار', DeliveryFees::label(new Shop(['slug' => 'bankai-sushi']), 'far', 'ar'));

        config(['delivery_fees.fee-shop' => ['town' => ['ar' => 'المغار'], 'local' => 20, 'far' => 35]]);
        [$charging] = $this->restaurant('fee-shop');
        [$free, $product] = $this->restaurant('free-shop');

        $this->get(route('restaurant.menu', $charging))->assertOk()->assertSee('id="deliveryZones"', false)->assertSee('داخل المغار')->assertSee('خارج المغار')->assertSee('data-fee="35"', false);
        $this->get(route('restaurant.menu', $free))->assertOk()->assertDontSee('id="deliveryZones"', false);
        $this->assertNull(DeliveryFees::for($free));
        $this->assertSame(80.0, (float) $this->order($free, $product, ['order_type' => 'delivery', 'customer_address' => 'المغار', 'delivery_zone' => 'far'])->json('total'));
    }

    public function test_bankai_sushi_itself_charges_20_in_maghar_and_35_outside_it(): void
    {
        [$shop, $product] = $this->restaurant('bankai-sushi');

        $in = $this->order($shop, $product, ['order_type' => 'delivery', 'customer_address' => 'المغار', 'delivery_zone' => 'local'])->assertOk();
        $out = $this->order($shop, $product, ['order_type' => 'delivery', 'customer_address' => 'الرامة', 'delivery_zone' => 'far'])->assertOk();
        $pickup = $this->order($shop, $product, ['order_type' => 'pickup'])->assertOk();

        $this->assertSame([100.0, 115.0, 80.0], [(float) $in->json('total'), (float) $out->json('total'), (float) $pickup->json('total')]);
        $this->get(route('restaurant.menu', $shop))->assertOk()->assertSee('داخل المغار')->assertSee('data-fee="20"', false)->assertSee('data-fee="35"', false);
    }
}
