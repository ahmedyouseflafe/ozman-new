<?php

namespace Tests\Feature;

use App\Models\{Category, Product, Shop, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** "نسّق طقمك" on a clothing shop's page: tops, trousers and shoes as rows, only when there's an outfit to make. */
class OutfitBuilderTest extends TestCase
{
    use RefreshDatabase;

    private function clothingShop(array $names): Shop
    {
        $owner = User::factory()->create(['role' => 'shop_owner', 'is_active' => true]);
        $shop = Shop::create(['user_id' => $owner->id, 'name' => 'ستايل', 'slug' => 'style-'.uniqid(), 'catalog_type' => 'clothing', 'is_active' => true, 'is_accepting_orders' => true]);
        $category = Category::create(['shop_id' => $shop->id, 'slug' => 'c-'.$shop->id, 'name' => 'Main', 'is_active' => true]);
        foreach ($names as $i => $name) {
            Product::create(['shop_id' => $shop->id, 'category_id' => $category->id, 'name' => $name, 'slug' => 'p-'.uniqid(), 'price' => 100 + $i,
                'is_active' => true, 'main_image' => 'products/x.jpg', 'catalog_attributes' => ['sizes' => ['M', 'L'], 'colors' => ['أسود']]]);
        }

        return $shop;
    }

    public function test_the_builder_shows_each_kind_of_piece_in_its_own_row(): void
    {
        $shop = $this->clothingShop(['قميص قطن أبيض', 'بنطلون جينز أزرق', 'حذاء رياضي أبيض', 'حزام جلد']);

        $html = $this->get(route('clothing.store', $shop))->assertOk()->assertSee('id="outfit"', false)->assertSee('href="#outfit"', false)->getContent();
        $this->assertStringContainsString('data-row="top"', $html);
        $this->assertStringContainsString('data-row="bottom"', $html);
        $this->assertStringContainsString('data-row="shoes"', $html);
        // A belt is none of the three, so it isn't offered as a piece of the outfit.
        $this->assertStringNotContainsString('حزام جلد', substr($html, strpos($html, 'id="outfit"'), strpos($html, 'id="catalog"') - strpos($html, 'id="outfit"')));
    }

    public function test_no_builder_when_the_shop_has_only_one_kind_of_piece(): void
    {
        $shop = $this->clothingShop(['قميص قطن أبيض', 'تيشيرت أسود']);

        $this->get(route('clothing.store', $shop))->assertOk()->assertDontSee('id="outfit"', false);
    }
}
