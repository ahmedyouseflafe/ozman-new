<?php

namespace Tests\Feature;

use App\Models\{ApiToken, Category, Product, Shop, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{Http, Storage};
use Tests\TestCase;

/** The shop's photo studio: the real product photo comes back with a clean background, shadow and light. */
class ProductPhotoStudioTest extends TestCase
{
    use RefreshDatabase;

    private const JPEG = "\xFF\xD8\xFF\xE0made-over";

    private function setUpShop(string $type = 'restaurant'): array
    {
        Storage::fake('public');
        config(['services.photoroom.key' => 'sandbox_k', 'services.photoroom.daily_limit' => 3]);
        $owner = User::factory()->create(['role' => 'shop_owner', 'is_active' => true]);
        $shop = Shop::create(['user_id' => $owner->id, 'name' => 'مطعم', 'slug' => 'r-'.uniqid(), 'catalog_type' => $type, 'is_active' => true]);
        $category = Category::create(['shop_id' => $shop->id, 'name' => 'Main', 'slug' => 'main-'.$shop->id]);
        Storage::disk('public')->put('products/main/burger.png', "\x89PNG\r\n\x1a\nburger");
        $product = Product::create(['shop_id' => $shop->id, 'category_id' => $category->id, 'name' => 'برغر', 'slug' => 'b-'.uniqid(),
            'price' => 30, 'is_active' => true, 'main_image' => 'storage/products/main/burger.png']);
        [, $token] = ApiToken::issue($owner);

        return [$owner, $shop, $product, ['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json']];
    }

    private function fields(HttpRequest $request): array
    {
        return collect($request->data())->mapWithKeys(fn ($part) => [$part['name'] => $part['contents']])->all();
    }

    public function test_the_app_gets_the_photo_back_on_white_with_shadow_and_light(): void
    {
        [, $shop, , $h] = $this->setUpShop();
        Http::fake(['image-api.photoroom.com/*' => Http::response(self::JPEG, 200, ['Content-Type' => 'image/jpeg'])]);

        $response = $this->post("/api/v1/merchant/shops/{$shop->id}/photo-studio", ['image' => UploadedFile::fake()->image('b.jpg', 300, 300)], $h)
            ->assertOk()->assertHeader('Content-Type', 'image/jpeg')->assertHeader('X-Photo-Watermark', '1');
        $this->assertSame(self::JPEG, $response->getContent());

        Http::assertSent(function (HttpRequest $request) {
            $fields = $this->fields($request);

            return $request->url() === 'https://image-api.photoroom.com/v2/edit' && $request->hasHeader('x-api-key', 'sandbox_k')
                && $fields['removeBackground'] === 'true' && $fields['background.color'] === 'FFFFFF' && $fields['shadow.mode'] === 'ai.soft'
                && $fields['lighting.mode'] === 'ai.preserve-hue-and-saturation' && $fields['export.format'] === 'jpeg'
                && str_starts_with($fields['imageFile'], "\xFF\xD8\xFF");
        });
    }

    public function test_a_scene_fits_the_kind_of_shop_and_the_saved_photo_can_be_used(): void
    {
        [, $shop, $product, $h] = $this->setUpShop('sweets');
        Http::fake(['image-api.photoroom.com/*' => Http::response(self::JPEG, 200, ['Content-Type' => 'image/jpeg'])]);

        $this->postJson("/api/v1/merchant/shops/{$shop->id}/photo-studio", ['style' => 'scene', 'product_id' => $product->id], $h)->assertOk();
        Http::assertSent(function (HttpRequest $request) {
            $fields = $this->fields($request);

            return str_contains($fields['background.prompt'], 'pastry shop') && ! isset($fields['background.color'])
                && str_starts_with($fields['imageFile'], "\x89PNG");
        });
    }

    public function test_only_the_shop_its_limit_and_the_photo_kinds_are_checked(): void
    {
        [, $shop, $product, $h] = $this->setUpShop();
        Http::fake(['image-api.photoroom.com/*' => Http::sequence()
            ->push(['error' => ['message' => 'bad']], 400)
            ->push(self::JPEG, 200, ['Content-Type' => 'image/jpeg'])]);

        $stranger = User::factory()->create(['role' => 'shop_owner', 'is_active' => true]);
        [, $token] = ApiToken::issue($stranger);
        $this->postJson("/api/v1/merchant/shops/{$shop->id}/photo-studio", ['product_id' => $product->id], ['Authorization' => 'Bearer '.$token])->assertForbidden();

        $this->post("/api/v1/merchant/shops/{$shop->id}/photo-studio", ['image' => UploadedFile::fake()->image('a.gif')], $h)->assertUnprocessable();
        $this->postJson("/api/v1/merchant/shops/{$shop->id}/photo-studio", [], $h)->assertUnprocessable()->assertJsonPath('message', 'اختار صورة المنتج أولاً.');

        // A failed try doesn't use up the shop's day.
        $this->postJson("/api/v1/merchant/shops/{$shop->id}/photo-studio", ['product_id' => $product->id], $h)->assertStatus(503);
        $this->assertSame(0, (int) cache('photo_studio:'.$shop->id.':'.today()->toDateString()));
        $this->postJson("/api/v1/merchant/shops/{$shop->id}/photo-studio", ['product_id' => $product->id], $h)->assertOk();

        cache()->put('photo_studio:'.$shop->id.':'.today()->toDateString(), 3, now()->endOfDay());
        $this->postJson("/api/v1/merchant/shops/{$shop->id}/photo-studio", ['product_id' => $product->id], $h)->assertStatus(429);

        config(['services.photoroom.key' => null]);
        $this->postJson("/api/v1/merchant/shops/{$shop->id}/photo-studio", ['product_id' => $product->id], $h)->assertStatus(503);
    }

    public function test_the_dashboard_forms_have_the_button_and_the_web_route_works(): void
    {
        [$owner, $shop, $product] = $this->setUpShop();
        Http::fake(['image-api.photoroom.com/*' => Http::response(self::JPEG, 200, ['Content-Type' => 'image/jpeg'])]);

        $this->actingAs($owner)->get(route('products.edit', $product))->assertOk()->assertSee('data-photo-studio', false);
        $this->actingAs($owner)->get(route('products.create', ['shop_id' => $shop->id]))->assertOk()->assertSee('data-photo-studio', false);
        $this->actingAs($owner)->post(route('products.photo-studio'), ['product_id' => $product->id, 'style' => 'soft'])
            ->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->actingAs($owner)->post(route('products.photo-studio'), ['shop_id' => $shop->id, 'image' => UploadedFile::fake()->image('n.png')])->assertOk();

        $other = User::factory()->create(['role' => 'shop_owner', 'is_active' => true]);
        $this->actingAs($other)->postJson(route('products.photo-studio'), ['product_id' => $product->id])->assertForbidden();
        // Without the key the forms don't show the button at all.
        config(['services.photoroom.key' => null]);
        $this->actingAs($owner)->get(route('products.edit', $product))->assertOk()->assertDontSee('data-photo-studio', false);
    }
}
