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

        $this->assertSame(['classic', 'showroom', 'home'], array_keys(ShopTemplates::for($shop)));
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
        $this->get(route('furniture.store', $shop))->assertOk()->assertSee('id="stStory"', false);
    }

    public function test_the_demo_command_never_runs_on_production(): void
    {
        $this->shop();
        $this->app->detectEnvironment(fn () => 'production');

        $this->artisan('ozman:demo-furniture')->assertFailed();
        $this->assertSame(0, Product::count());
    }

    public function test_the_home_look_shows_the_shop_room_by_room_with_a_dot_on_every_piece(): void
    {
        $shop = $this->shop(['template' => 'home']);
        $sofa = $this->piece($shop, 'كنبة بيج', ['price' => 2600]);
        $table = $this->piece($shop, 'طاولة قهوة', ['price' => 540, 'discount_price' => 500]);
        $gone = $this->piece($shop, 'قطعة موقوفة', ['is_active' => false]);
        $shop->update(['template_options' => ['rooms' => [
            ['name' => 'الصالون', 'image' => 'storage/shops/1/rooms/a.jpg', 'spots' => [
                ['product' => $sofa->id, 'x' => 22, 'y' => 45], ['product' => $table->id, 'x' => 140, 'y' => 84], ['product' => $gone->id, 'x' => 50, 'y' => 50],
            ]],
            // A room whose pieces are all gone is not shown.
            ['name' => 'غرفة فاضية', 'image' => 'storage/shops/1/rooms/b.jpg', 'spots' => [['product' => $gone->id, 'x' => 10, 'y' => 10]]],
        ]]]);

        $page = $this->get(route('furniture.store', $shop))->assertOk();
        $page->assertSee('data-template="home"', false)->assertSee('id="hmRoom0"', false)->assertDontSee('id="hmRoom1"', false)
            ->assertSee('data-spot="'.$sofa->id.'"', false)->assertSee('data-spot="'.$table->id.'"', false)->assertDontSee('data-spot="'.$gone->id.'"', false)
            // A dot is kept inside the photo, and the room's price is its pieces' prices (the offer price where there is one).
            ->assertSee('--x: 98%', false)->assertSee('data-take="'.$sofa->id.','.$table->id.'"', false)->assertSee('3,100');
    }

    public function test_the_home_look_without_rooms_is_a_plain_catalogue(): void
    {
        $shop = $this->shop(['template' => 'home']);
        $this->piece($shop, 'طاولة قهوة');

        $this->get(route('furniture.store', $shop))->assertOk()->assertSee('data-template="home"', false)->assertDontSee('hm-room', false)->assertSee('طاولة قهوة');
    }

    public function test_the_room_planner_offers_only_pieces_with_a_model(): void
    {
        $shop = $this->shop(['template' => 'showroom']);
        $sofa = $this->piece($shop, 'كنبة مخمل', ['model_3d' => 'products/3d/1/sofa.glb', 'model_3d_size' => ['w' => 219, 'd' => 102, 'h' => 79],
            'catalog_attributes' => ['model_colors' => [['variant' => 'Navy', 'name' => 'كحلي', 'hex' => '#213a7c']]]]);
        $table = $this->piece($shop, 'طاولة قهوة');
        $hidden = $this->piece($shop, 'كرسي موقوف', ['model_3d' => 'x.glb', 'is_active' => false]);

        $page = $this->get(route('furniture.planner', $shop))->assertOk();
        $page->assertSee('data-piece="'.$sofa->id.'"', false)->assertDontSee('data-piece="'.$table->id.'"', false)->assertDontSee('data-piece="'.$hidden->id.'"', false)
            ->assertSee('"variant":"Navy"', false)->assertSee('planner/planner.js', false);
        // The shop's page leads to it.
        $this->get(route('furniture.store', $shop))->assertSee(route('furniture.planner', $shop), false);
    }

    public function test_the_room_planner_is_only_for_furniture_shops(): void
    {
        $shop = $this->shop(['catalog_type' => 'restaurant']);

        $this->get('/home-furniture/'.$shop->slug.'/planner')->assertNotFound();
    }

    public function test_the_camera_designer_offers_the_pieces_with_a_model_and_names_the_engine_it_uses(): void
    {
        $shop = $this->shop(['template' => 'showroom']);
        $sofa = $this->piece($shop, 'كنبة مخمل', ['model_3d' => 'products/3d/1/sofa.glb']);
        $table = $this->piece($shop, 'طاولة قهوة');

        $this->get(route('furniture.live', $shop))->assertOk()
            ->assertSee('data-piece="'.$sofa->id.'"', false)->assertDontSee('data-piece="'.$table->id.'"', false)
            // The engine's licence asks that its maker and its licence are named where it is used.
            ->assertSee('Niantic Spatial')->assertSee('XR Engine License')->assertSee('@8thwall/engine-binary@1.0.0', false);
        $this->get(route('furniture.planner', $shop))->assertSee(route('furniture.live', $shop), false);
    }

    public function test_a_piece_with_a_story_opens_the_showroom_in_place_of_the_live_3d_show(): void
    {
        $shop = $this->shop(['template' => 'showroom']);
        $sofa = $this->piece($shop, 'كنبة مخمل', ['model_3d' => 'products/3d/1/sofa.glb']);
        $shop->update(['template_options' => ['story' => ['base' => 'templates/showroom/story/demo-sofa/f-', 'count' => 120, 'product' => $sofa->id, 'chapters' => [
            ['from' => 0, 'bg' => '#ece6dc', 'ink' => '#1d1a16', 'title' => ['ar' => 'صُنعت|لتحضنك.', 'en' => 'Made|to hold you.']],
            ['from' => 0.8, 'bg' => '#14213f', 'ink' => '#f5efe4', 'title' => ['ar' => 'ببيتك.'], 'act' => 'room'],
        ]]]]);

        $this->get(route('furniture.store', $shop))->assertOk()
            ->assertSee('id="stStory"', false)->assertDontSee('id="srShow"', false)->assertSee('data-count="120"', false)
            ->assertSee('<span>صُنعت</span><span>لتحضنك.</span>', false)->assertSee('data-bg="#14213f"', false)->assertSee('data-ar="'.$sofa->id.'"', false);
        // A story whose piece is gone is not shown: the page falls back to the live show.
        $sofa->update(['is_active' => false]);
        $this->piece($shop, 'كرسي', ['model_3d' => 'b.glb']);
        $this->get(route('furniture.store', $shop))->assertOk()->assertDontSee('id="stStory"', false)->assertSee('id="srShow"', false);
    }

    public function test_an_opening_film_fills_the_first_screen_and_the_pieces_story_stays_reachable(): void
    {
        $shop = $this->shop(['template' => 'showroom']);
        $sofa = $this->piece($shop, 'كنبة مخمل', ['model_3d' => 'products/3d/1/sofa.glb']);
        $chapters = [['from' => 0, 'title' => ['ar' => 'كل بيت|بيبدأ فاضي.']], ['from' => 0.8, 'title' => ['ar' => 'صار بيت.'], 'act' => 'browse']];
        $shop->update(['template_options' => [
            'story' => ['base' => 'templates/showroom/story/demo-sofa/f-', 'count' => 120, 'product' => $sofa->id, 'chapters' => [['from' => 0, 'title' => ['ar' => 'صُنعت|لتحضنك.']]]],
            'film' => ['base' => 'templates/showroom/story/demo-room/f-', 'count' => 192, 'width' => 1280, 'height' => 720,
                'base_tall' => 'templates/showroom/story/demo-room-tall/f-', 'count_tall' => 192, 'chapters' => $chapters],
        ]]);

        $this->get(route('furniture.store', $shop))->assertOk()
            ->assertSee('class="st st-film"', false)->assertSee('data-count="192"', false)->assertSee('demo-room-tall/f-', false)
            ->assertSee('width="1280" height="720"', false)->assertSee('بيبدأ فاضي.')->assertSee('href="#srCatalog"', false)
            ->assertDontSee('صُنعت')->assertDontSee('id="srShow"', false)->assertSee('id="srCatalog"', false);
        // Nothing is sold from the film itself.
        $this->assertStringNotContainsString('data-add="0"', $this->get(route('furniture.store', $shop))->getContent());

        $this->get(route('furniture.store', $shop).'?open=story')->assertOk()->assertSee('صُنعت')->assertDontSee('st-film', false);
        $this->assertFileExists(public_path('templates/showroom/story/demo-room/f-191.webp'));
        $this->assertFileExists(public_path('templates/showroom/story/demo-room-tall/f-191.webp'));
    }
}
