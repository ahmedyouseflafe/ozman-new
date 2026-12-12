<?php

namespace Tests\Feature;

use App\Models\{Category, Product, Shop, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** The demo restaurant's meals get real stock photos on staging, and never on production. */
class DemoMealPhotosTest extends TestCase
{
    use RefreshDatabase;

    private function demoMeal(string $name): Product
    {
        $owner = User::factory()->create(['role' => 'shop_owner', 'is_active' => true]);
        $shop = Shop::firstOrCreate(['slug' => 'demo-restaurant'], ['user_id' => $owner->id, 'name' => 'مطعم الديمو', 'catalog_type' => 'restaurant', 'is_active' => true]);
        $category = Category::firstOrCreate(['shop_id' => $shop->id, 'name' => 'برغر'], ['slug' => 'c-'.uniqid(), 'is_active' => true]);

        return Product::create(['shop_id' => $shop->id, 'category_id' => $category->id, 'name' => $name, 'slug' => 'p-'.uniqid(), 'price' => 30, 'is_active' => true]);
    }

    public function test_demo_meals_get_a_photo_and_keep_one_they_already_have(): void
    {
        Storage::fake('public');
        Http::fake(['images.pexels.com/*' => Http::response("\xFF\xD8\xFF".str_repeat('x', 200), 200, ['Content-Type' => 'image/jpeg'])]);
        $burger = $this->demoMeal('برغر لحمة دبل');
        $own = $this->demoMeal('برغر دجاج كرسبي');
        $own->update(['main_image' => 'storage/products/mine.jpg']);
        $other = $this->demoMeal('وجبة مش بالقائمة');

        $this->artisan('ozman:demo-meal-photos')->assertSuccessful();

        $this->assertSame('storage/products/demo-meals/34491414.jpg', $burger->fresh()->main_image);
        Storage::disk('public')->assertExists('products/demo-meals/34491414.jpg');
        $this->assertSame('storage/products/mine.jpg', $own->fresh()->main_image);
        $this->assertNull($other->fresh()->main_image);
    }

    public function test_a_cut_out_replaces_the_stock_photo_but_not_someone_elses_photo(): void
    {
        Storage::fake('public');
        Http::fake();
        $chicken = $this->demoMeal('برغر دجاج كرسبي');
        $chicken->update(['main_image' => 'storage/products/demo-meals/31190336.jpg']);

        $this->artisan('ozman:demo-meal-photos')->assertSuccessful();
        $this->assertSame('storage/products/demo-meals/chicken-burger-cut.jpg', $chicken->fresh()->main_image);
        // The same meal also gets its photo cut into parts, and the noir look puts them on the page.
        $cut = $chicken->fresh()->photo_layers;
        $this->assertCount(8, $cut['layers']);
        $this->assertStringStartsWith('storage/products/demo-meals/chicken-burger-layers/bun-bottom.webp?v=', $cut['layers'][0]['src']);
        Storage::disk('public')->assertExists('products/demo-meals/chicken-burger-layers/bun-top.webp');
        $this->get('/restaurants/demo-restaurant?template=noir')->assertOk()->assertSee('data-layers=', false)->assertSee('chicken-burger-layers\/cheese.webp', false);
        Storage::disk('public')->assertExists('products/demo-meals/chicken-burger-cut.jpg');

        $chicken->update(['main_image' => 'storage/products/mine.jpg']);
        $this->artisan('ozman:demo-meal-photos')->assertSuccessful();
        $this->assertSame('storage/products/mine.jpg', $chicken->fresh()->main_image);
        Http::assertNothingSent();
    }

    public function test_anything_that_is_not_a_photo_is_not_kept_and_production_is_refused(): void
    {
        Storage::fake('public');
        Http::fake(['images.pexels.com/*' => Http::response('<html>blocked</html>', 200)]);
        $burger = $this->demoMeal('برغر لحمة دبل');

        $this->artisan('ozman:demo-meal-photos')->assertSuccessful();
        $this->assertNull($burger->fresh()->main_image);

        $this->app['env'] = 'production';
        $this->artisan('ozman:demo-meal-photos')->assertFailed();
        Http::assertSentCount(1);
    }
}
