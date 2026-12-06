<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\V1\Presenter;
use App\Models\{Category, Product, Shop, User};
use App\Services\Products\MealParts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** 3D is the main look: meals turn on the menu, clothes hang on a hanger, models turn; the same in the baskets. */
class ThreeDLookTest extends TestCase
{
    use RefreshDatabase;

    private function shop(string $type): array
    {
        $owner = User::factory()->create(['role' => 'shop_owner', 'is_active' => true]);
        $shop = Shop::create(['user_id' => $owner->id, 'name' => 'محل '.$type, 'slug' => $type.'-'.uniqid(), 'catalog_type' => $type, 'is_active' => true, 'is_accepting_orders' => true]);
        $category = Category::create(['shop_id' => $shop->id, 'slug' => 'c-'.$shop->id, 'name' => 'Main', 'is_active' => true]);
        $product = Product::create(['shop_id' => $shop->id, 'category_id' => $category->id, 'name' => 'قطعة', 'slug' => 'p-'.uniqid(), 'price' => 50, 'is_active' => true,
            'main_image' => 'products/x.jpg']);

        return [$shop, $product];
    }

    public function test_the_menu_clothes_and_product_data_carry_what_the_3d_needs(): void
    {
        [$restaurant, $burger] = $this->shop('restaurant');
        app(MealParts::class)->confirm($burger, [['name' => 'خبز', 'layer' => 'bun_top'], ['name' => 'بصل', 'layer' => 'onion', 'removable' => true], ['name' => 'خبز', 'layer' => 'bun_bottom']], 'burger');
        $this->get(route('restaurant.menu', $restaurant))->assertOk()
            ->assertSee('meal-builder.js')->assertSee('"shape":"burger"', false)->assertSee('products\/x.jpg', false)
            ->assertSee('drawCartThumbs', false)->assertSee('cart-without', false);

        [$clothing, $shirt] = $this->shop('clothing');
        $shirt->update(['model_3d' => 'products/3d/1/shirt.glb']);
        $this->get(route('clothing.store', $clothing))->assertOk()
            ->assertSee('clothing-3d.js')->assertSee('data-model="'.asset('storage/products/3d/1/shirt.glb').'"', false);

        $this->assertSame(asset('storage/products/3d/1/shirt.glb'), Presenter::product($shirt->fresh())['model_url']);
        $this->assertNull(Presenter::product($burger->fresh())['model_url']);
        $this->assertSame('burger', Presenter::product($burger->fresh(), true)['meal_parts']['shape']);

        // The page the app shows: the meal alone, in the app's language, starting without what was taken out.
        $this->get(route('products.meal-3d', [$burger, 'lang' => 'he', 'removed' => 'بصل']))->assertOk()
            ->assertSee('meal-builder.js')->assertSee('OzmanApp', false)->assertSee('"without":"\u05d1\u05dc\u05d9"', false)->assertSee('["\u0628\u0635\u0644"]', false);
        $this->get(route('products.meal-3d', [$burger, 'mode' => 'thumb']))->assertOk()->assertSee('<body class="thumb">', false);
        $this->get(route('products.meal-3d', $shirt))->assertNotFound();
    }
}
