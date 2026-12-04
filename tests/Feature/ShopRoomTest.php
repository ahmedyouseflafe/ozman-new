<?php

namespace Tests\Feature;

use App\Models\{Category, Product, Shop, User};
use App\Services\Assistant\CustomerAssistantTools;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Walking into a shop: its sections and products in a 3D room, a door on its page, and Fulla can take you there. */
class ShopRoomTest extends TestCase
{
    use RefreshDatabase;

    private function shopWithProducts(): array
    {
        $owner = User::factory()->create(['role' => 'shop_owner', 'is_active' => true]);
        $shop = Shop::create(['user_id' => $owner->id, 'name' => 'ستايل', 'slug' => 'style-'.uniqid(), 'catalog_type' => 'clothing', 'is_active' => true, 'is_accepting_orders' => true]);
        $jackets = Category::create(['shop_id' => $shop->id, 'name' => 'جاكيتات', 'slug' => 'jk-'.$shop->id, 'is_active' => true]);
        $shoes = Category::create(['shop_id' => $shop->id, 'name' => 'أحذية', 'slug' => 'sh-'.$shop->id, 'is_active' => true]);
        $make = fn (Category $c, string $name, float $price, ?float $sale = null) => Product::create(['shop_id' => $shop->id, 'category_id' => $c->id,
            'name' => $name, 'slug' => 'p-'.uniqid(), 'price' => $price, 'discount_price' => $sale, 'is_active' => true]);

        return [$shop, [
            $make($jackets, 'جاكيت شتوي', 249, 199), $make($jackets, 'جاكيت منفوخ', 299, 259), $make($jackets, 'جاكيت مطر', 129),
            $make($shoes, 'سنيكرز أبيض', 199), $make($shoes, 'بوط شتوي', 249),
        ]];
    }

    public function test_the_room_has_a_bay_per_section_with_offers_first(): void
    {
        [$shop, $products] = $this->shopWithProducts();
        Product::create(['shop_id' => $shop->id, 'category_id' => $products[0]->category_id, 'name' => 'مخفي', 'slug' => 'hidden', 'price' => 10, 'is_active' => false]);

        $response = $this->get(route('shop.room', $shop))->assertOk()
            ->assertSee('id="room"', false)->assertSee('vendor/three/three.module.min.js', false)->assertSee('shop-room.js', false)
            ->assertDontSee('مخفي');
        $room = $response->viewData('room');
        $this->assertSame(['العروض', 'جاكيتات', 'أحذية'], collect($room['sections'])->pluck('name')->all());
        $this->assertEqualsCanonicalizing(['جاكيت شتوي', 'جاكيت منفوخ'], collect($room['sections'][0]['products'])->pluck('name')->all());
        $first = $room['sections'][1]['products'][0];
        $this->assertSame(route('share.product', $first['id']), $first['url']);
        $this->assertArrayHasKey('final_price', $first);
    }

    public function test_a_closed_shop_has_no_room_and_storefronts_have_the_door(): void
    {
        [$shop] = $this->shopWithProducts();
        $this->get($shop->publicUrl())->assertOk()->assertSee(route('shop.room', $shop), false);
        $shop->update(['is_active' => false]);
        $this->get(route('shop.room', $shop))->assertNotFound();
    }

    public function test_each_kind_of_shop_gets_its_own_room(): void
    {
        [$shop] = $this->shopWithProducts();
        $this->get(route('shop.room', $shop))->assertSee('data-theme="clothing"', false)->assertSee('تفضّل… شوف التشكيلة الجديدة');
        $shop->update(['catalog_type' => 'restaurant']);
        $this->get(route('shop.room', $shop))->assertSee('data-theme="restaurant"', false)->assertSee('تفضّل… الطاولة جاهزة والمنيو عالحيط');
    }

    public function test_fulla_can_open_the_room_on_the_website(): void
    {
        [$shop] = $this->shopWithProducts();
        $tools = app(CustomerAssistantTools::class);
        $tools->robot = true;
        $tools->surface = 'web';
        $cards = [];
        $tools->run('open_page', ['page' => 'shop_room', 'id' => $shop->id], null, $cards);
        $this->assertSame(route('shop.room', $shop), CustomerAssistantTools::cardsFor($cards)['open']['url']);
    }

    public function test_a_product_with_a_3d_model_is_marked_in_the_room_and_fulla_can_show_it_at_home(): void
    {
        [$shop, $products] = $this->shopWithProducts();
        [$sofa, $plain] = [$products[2], $products[3]];
        $sofa->update(['model_3d' => 'products/3d/sofa.glb', 'model_3d_size' => ['w' => 180, 'd' => 85, 'h' => 80]]);

        $room = $this->get(route('shop.room', $shop))->assertOk()->assertSee('model-viewer.min.js', false)->viewData('room');
        $row = collect($room['sections'])->flatMap(fn ($s) => $s['products'])->firstWhere('id', $sofa->id);
        $this->assertSame(asset('storage/products/3d/sofa.glb'), $row['model']);
        $this->assertSame(['w' => 180, 'd' => 85, 'h' => 80], $row['model_size']);
        $this->assertNull(collect($room['sections'])->flatMap(fn ($s) => $s['products'])->firstWhere('id', $plain->id)['model']);

        $tools = app(CustomerAssistantTools::class);
        $tools->robot = true;
        $tools->surface = 'web';
        $cards = [];
        $found = collect($tools->run('search_products', ['query' => 'جاكيت مطر'], null, $cards)['products'])->firstWhere('id', $sofa->id);
        $this->assertTrue($found['ar']);
        $tools->run('open_page', ['page' => 'product_ar', 'id' => $sofa->id], null, $cards);
        $this->assertSame(route('products.ar', $sofa->id), CustomerAssistantTools::cardsFor($cards)['open']['url']);
        $this->assertArrayHasKey('error', $tools->run('open_page', ['page' => 'product_ar', 'id' => $plain->id], null, $cards));
    }
}
