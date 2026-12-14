<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use App\Support\ShopTemplates;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FurnitureShowroomTest extends TestCase
{
    use RefreshDatabase;

    private function shop(array $attributes = []): Shop
    {
        $owner = User::factory()->create();

        return Shop::create(array_merge([
            'user_id' => $owner->id, 'name' => 'بيت الأثاث', 'slug' => 'demo-furniture', 'catalog_type' => 'furniture_appliances',
            'is_active' => true, 'phone' => '0590000000',
        ], $attributes));
    }

    private function piece(Shop $shop, string $name, array $attributes = []): Product
    {
        $category = Category::firstOrCreate(['shop_id' => $shop->id, 'name' => 'كنب'], ['slug' => 'sofas-'.$shop->id, 'is_active' => true]);

        return Product::create(array_merge([
            'shop_id' => $shop->id, 'category_id' => $category->id, 'name' => $name, 'slug' => 'p-'.md5($name), 'price' => 500, 'is_active' => true,
        ], $attributes));
    }

    public function test_a_furniture_shop_keeps_the_classic_page_until_it_picks_the_showroom(): void
    {
        $shop = $this->shop();
        $this->piece($shop, 'كنبة');

        $this->assertSame(['classic', 'showroom'], array_keys(ShopTemplates::for($shop)));
        $this->get(route('furniture.store', $shop))->assertOk()->assertDontSee('data-template="showroom"', false);
        $this->get(route('furniture.store', $shop).'?template=showroom')->assertOk()->assertSee('data-template="showroom"', false);
    }

    public function test_the_showroom_gives_pieces_with_a_model_a_screen_of_their_own_and_lists_every_piece(): void
    {
        $shop = $this->shop(['template' => 'showroom', 'template_options' => ['title' => 'بيتك أحلى معنا', 'accent' => '#224466']]);
        $sofa = $this->piece($shop, 'كنبة مخمل', ['model_3d' => 'products/3d/1/sofa.glb', 'model_3d_size' => ['w' => 219, 'd' => 102, 'h' => 79],
            'catalog_attributes' => ['model_colors' => [['variant' => 'Navy', 'name' => 'كحلي', 'hex' => '#213a7c']]]]);
        $table = $this->piece($shop, 'طاولة قهوة');

        $page = $this->get(route('furniture.store', $shop))->assertOk();
        $page->assertSee('id="srShow"', false)->assertSee('--sr-accent: #224466', false)->assertSee('أحلى معنا')
            ->assertSee('data-colour="Navy"', false)->assertSee('data-ar="'.$sofa->id.'"', false)
            ->assertSee('data-open="'.$table->id.'"', false)->assertSee(str_replace('/', '\/', route('products.ar', $sofa)), false);
        // Only the piece with a model is on the stage; the table is in the catalogue alone.
        $this->assertSame([$sofa->id], ShopTemplates::pieces($shop, collect([$sofa, $table]))->pluck('id')->all());
    }

    public function test_the_showroom_without_any_model_is_a_plain_catalogue(): void
    {
        $shop = $this->shop(['template' => 'showroom']);
        $this->piece($shop, 'طاولة قهوة');

        $this->get(route('furniture.store', $shop))->assertOk()->assertDontSee('id="srShow"', false)->assertSee('طاولة قهوة');
    }

    public function test_the_shop_picks_which_pieces_open_the_page(): void
    {
        $shop = $this->shop(['template' => 'showroom']);
        $first = $this->piece($shop, 'كنبة', ['model_3d' => 'a.glb', 'is_featured' => true]);
        $second = $this->piece($shop, 'كرسي', ['model_3d' => 'b.glb']);
        $shop->update(['template_options' => ['featured' => [$second->id]]]);

        $this->assertSame([$second->id], ShopTemplates::pieces($shop->fresh(), collect([$first, $second]))->pluck('id')->all());
    }

    public function test_the_demo_command_gives_the_demo_shop_models_photos_and_the_showroom_look(): void
    {
        Storage::fake('public');
        Http::fake([
            'images.pexels.com/*' => Http::response("\xFF\xD8\xFF".str_repeat('0', 40)),
        ]);
        $shop = $this->shop();
        $table = $this->piece($shop, 'طاولة قهوة خشب');

        $this->artisan('ozman:demo-furniture')->assertSuccessful();

        $sofa = Product::where('shop_id', $shop->id)->where('name', 'كنبة ثلاث مقاعد')->firstOrFail();
        $this->assertSame('showroom', $shop->fresh()->template);
        $this->assertTrue(Storage::disk('public')->exists($sofa->model_3d));
        $this->assertStringStartsWith('glTF', Storage::disk('public')->get($sofa->model_3d));
        $this->assertSame(['w' => 219, 'd' => 102, 'h' => 79], $sofa->model_3d_size);
        $this->assertContains('كحلي', $sofa->catalog_attributes['colors']);
        $this->assertStringStartsWith('storage/products/demo-furniture/', $sofa->main_image);
        $this->assertStringStartsWith('storage/products/demo-furniture/photo-', $table->fresh()->main_image);
        $this->get(route('furniture.store', $shop))->assertOk()->assertSee('id="srShow"', false);
    }

    public function test_the_demo_command_never_runs_on_production(): void
    {
        $this->shop();
        $this->app->detectEnvironment(fn () => 'production');

        $this->artisan('ozman:demo-furniture')->assertFailed();
        $this->assertSame(0, Product::count());
    }
}
