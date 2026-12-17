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

        $this->assertSame(['classic', 'showroom', 'luxe'], array_keys(ShopTemplates::for($shop)));
        $this->get(route('furniture.store', $shop))->assertOk()->assertDontSee('data-template="showroom"', false);
        $this->get(route('furniture.store', $shop).'?template=showroom')->assertOk()->assertSee('data-template="showroom"', false);
    }

    public function test_the_showroom_gives_pieces_with_a_model_a_screen_of_their_own_and_lists_every_piece(): void
    {
        // With the film turned off, the pieces themselves open the page.
        $shop = $this->shop(['template' => 'showroom', 'template_options' => ['title' => 'بيتك أحلى معنا', 'accent' => '#224466', 'film' => ['key' => 'none']]]);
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
        $shop->update(['template_options' => ['film' => ['key' => 'none'], 'story' => ['base' => 'templates/showroom/story/demo-sofa/f-', 'count' => 120, 'product' => $sofa->id, 'chapters' => [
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

    public function test_the_showroom_opens_with_its_film_and_the_pieces_story_stays_reachable(): void
    {
        $shop = $this->shop(['template' => 'showroom']);
        $sofa = $this->piece($shop, 'كنبة مخمل', ['model_3d' => 'products/3d/1/sofa.glb']);
        $shop->update(['template_options' => [
            'story' => ['base' => 'templates/showroom/story/demo-sofa/f-', 'count' => 120, 'product' => $sofa->id, 'chapters' => [['from' => 0, 'title' => ['ar' => 'صُنعت|لتحضنك.']]]],
        ]]);

        $page = $this->get(route('furniture.store', $shop))->assertOk()
            ->assertSee('class="st st-film"', false)->assertSee('data-count="192"', false)->assertSee('demo-room-tall/f-', false)
            ->assertSee('width="1280" height="720"', false)->assertSee('بيبدأ فاضي.')->assertSee('href="#srCatalog"', false)
            ->assertDontSee('صُنعت')->assertDontSee('id="srShow"', false)->assertSee('id="srCatalog"', false);
        // Nothing is sold from the film itself, and its pictures carry the time they were cut.
        $this->assertStringNotContainsString('data-add="0"', $page->getContent());
        $this->assertMatchesRegularExpression('/data-v="\d{6,}"/', $page->getContent());

        $this->get(route('furniture.store', $shop).'?open=story')->assertOk()->assertSee('صُنعت')->assertDontSee('st-film', false);
        foreach (config('shop_films') as $film) {
            $this->assertFileExists(public_path($film['base'].sprintf('%03d', $film['count'] - 1).'.webp'));
            $this->assertFileExists(public_path($film['base_tall'].sprintf('%03d', $film['count_tall'] - 1).'.webp'));
        }
    }

    public function test_a_shop_writes_its_own_headlines_over_the_film_or_turns_the_film_off(): void
    {
        $shop = $this->shop(['template' => 'showroom', 'template_options' => ['film' => ['key' => 'room-born', 'headlines' => ['room-born' => [
            0 => ['ar' => 'بيتك بيستاهل الأحلى', 'he' => '', 'en' => 'Your home deserves better'],
        ]]]]]);
        $this->piece($shop, 'كنبة', ['model_3d' => 'products/3d/1/sofa.glb']);

        $film = ShopTemplates::film($shop);
        $this->assertSame('بيتك بيستاهل|الأحلى', $film['chapters'][0]['title']['ar']);
        $this->assertSame('כל בית|מתחיל ריק.', $film['chapters'][0]['title']['he']);
        $this->assertSame('قطعة|ورا قطعة.', $film['chapters'][1]['title']['ar']);
        $this->assertSame('browse', $film['chapters'][3]['act']);
        $this->get(route('furniture.store', $shop))->assertOk()->assertSee('بيتك بيستاهل')->assertDontSee('بيبدأ فاضي.');

        $shop->update(['template_options' => ['film' => ['key' => 'none']]]);
        $this->assertNull(ShopTemplates::film($shop->fresh()));
        $this->get(route('furniture.store', $shop))->assertOk()->assertDontSee('st-film', false)->assertSee('id="srShow"', false);
    }

    public function test_the_luxe_look_is_a_dark_page_that_opens_with_its_own_film(): void
    {
        $shop = $this->shop(['template' => 'luxe']);
        $this->piece($shop, 'كنبة مخمل', ['model_3d' => 'products/3d/1/sofa.glb']);
        $this->piece($shop, 'طاولة قهوة');

        $this->assertSame(['night-light'], array_keys(ShopTemplates::films($shop)));
        $this->get(route('furniture.store', $shop))->assertOk()
            ->assertSee('data-template="luxe"', false)->assertSee('class="sr lx"', false)->assertSee('templates/luxe/luxe.css', false)
            ->assertSee('name="color-scheme" content="dark"', false)->assertSee('class="st st-film"', false)->assertSee('night-light/f-', false)
            ->assertSee('لحد ما')->assertDontSee('id="srShow"', false)->assertSee('كنبة مخمل')->assertSee('طاولة قهوة')->assertSee('data-no="01"', false);
        // The owner's preview link shows it without saving anything.
        $plain = $this->shop(['slug' => 'plain-furniture']);
        $this->piece($plain, 'خزانة');
        $this->get(route('furniture.store', $plain).'?template=luxe')->assertOk()->assertSee('data-template="luxe"', false);
        $this->assertNull($plain->fresh()->template);
    }

    public function test_the_owner_picks_the_opening_film_and_writes_its_headlines_from_the_dashboard(): void
    {
        $shop = $this->shop(['template' => 'showroom']);
        $this->piece($shop, 'كنبة', ['model_3d' => 'products/3d/1/sofa.glb']);
        $owner = $shop->user;
        $owner->forceFill(['role' => 'shop_owner', 'is_active' => true])->save();

        $this->actingAs($owner)->get(route('shop-templates.index', $shop))->assertOk()
            ->assertSee('فيلم الافتتاح')->assertSee('الغرفة بتتفرش')->assertSee('name="film_lines[0][ar]"', false)->assertSee('placeholder="كل بيت بيبدأ فاضي."', false)
            ->assertDontSee('value="night-light"', false);

        // Own words over the look's own film: only the words are stored.
        $this->actingAs($owner)->put(route('shop-templates.options', $shop), ['film_key' => 'room-born',
            'film_lines' => [0 => ['ar' => ' بيتك بيستاهل الأحلى ', 'he' => '', 'en' => ''], 3 => ['ar' => '', 'he' => '', 'en' => 'Welcome home']]])->assertRedirect();
        $this->assertSame(['headlines' => ['room-born' => [0 => ['ar' => 'بيتك بيستاهل الأحلى'], 3 => ['en' => 'Welcome home']]]], $shop->fresh()->template_options['film']);
        $this->get(route('furniture.store', $shop))->assertSee('بيتك بيستاهل')->assertSee('قطعة');

        // Turned off: the words stay for the day it is turned on again.
        $this->actingAs($owner)->put(route('shop-templates.options', $shop), ['film_key' => 'none'])->assertRedirect();
        $this->assertSame('none', $shop->fresh()->template_options['film']['key']);
        $this->assertArrayHasKey('room-born', $shop->fresh()->template_options['film']['headlines']);
        $this->get(route('furniture.store', $shop))->assertDontSee('st-film', false);

        // Back to the look's own film with its own words: nothing is left stored.
        $this->actingAs($owner)->put(route('shop-templates.options', $shop), ['film_key' => 'room-born', 'film_lines' => []])->assertRedirect();
        $this->assertArrayNotHasKey('film', (array) $shop->fresh()->template_options);

        // A film of another look, or a made-up one, is refused; a stranger cannot touch the shop.
        $this->actingAs($owner)->put(route('shop-templates.options', $shop), ['film_key' => 'night-light'])->assertSessionHasErrors('film_key');
        $stranger = User::factory()->create(['role' => 'shop_owner', 'is_active' => true]);
        $this->actingAs($stranger)->put(route('shop-templates.options', $shop), ['film_key' => 'none'])->assertForbidden();
    }
}
