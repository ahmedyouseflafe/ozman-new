<?php

namespace Tests\Feature;

use App\Models\{ApiToken, Category, Product, PromoterProfile, Shop, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{Http, Storage};
use Tests\TestCase;

/** The promoter's own page in the app: their pictures show (also hidden or waiting ones), and the AI writes posts with them. */
class PromoterAppStudioTest extends TestCase
{
    use RefreshDatabase;

    private function promoter(bool $approved = true): array
    {
        $user = User::factory()->create(['role' => 'promoter', 'is_active' => true]);
        $profile = PromoterProfile::create(['user_id' => $user->id, 'display_name' => 'سارة', 'slug' => 'sara-'.uniqid(), 'is_active' => true,
            'bio' => 'بحب الأكل الطيب', 'approved_at' => $approved ? now() : null]);
        [, $plain] = ApiToken::issue($user);

        return [$profile, ['Authorization' => 'Bearer '.$plain, 'Accept' => 'application/json']];
    }

    public function test_the_owner_sees_hidden_and_waiting_pictures_through_signed_links_others_dont(): void
    {
        Storage::fake('local');
        [$profile, $auth] = $this->promoter(approved: false);
        Storage::disk('local')->put('promoters/avatars/a.jpg', 'avatar');
        Storage::disk('local')->put('promoters/posts/p.jpg', 'picture');
        $profile->update(['avatar' => 'promoters/avatars/a.jpg']);
        $post = $profile->posts()->create(['kind' => 'post', 'type' => 'image', 'media' => 'promoters/posts/p.jpg', 'is_active' => false]);

        $json = $this->getJson('/api/v1/me/promoter', $auth)->assertOk()->json();
        $avatar = $json['profile']['avatar'];
        $media = $json['posts'][0]['media'];
        $this->assertStringContainsString('signature=', $avatar);
        $this->assertStringContainsString('signature=', $media);

        // The app's picture loader sends no login: the signed links still work.
        $this->app['auth']->forgetGuards();
        $this->get($avatar)->assertOk();
        $this->get($media)->assertOk();
        // The plain links, or a changed signed link, show nothing of a page that isn't public.
        $this->get(route('promoters.media', [$post, 'media']))->assertNotFound();
        $this->get(route('promoters.avatar', $profile))->assertNotFound();
        $this->get(str_replace('/'.$post->id.'/', '/'.($post->id + 1).'/', $media))->assertNotFound();
    }

    public function test_the_ai_writes_the_post_from_the_photo_the_shop_and_the_idea(): void
    {
        config(['services.anthropic.key' => 'k']);
        [$profile, $auth] = $this->promoter();
        $shop = Shop::create(['user_id' => User::factory()->create(['role' => 'shop_owner'])->id, 'name' => 'حلويات البلد', 'slug' => 'sweets-'.uniqid(), 'is_active' => true]);
        $category = Category::create(['shop_id' => $shop->id, 'name' => 'Main', 'slug' => 'main-'.$shop->id, 'is_active' => true]);
        Product::create(['shop_id' => $shop->id, 'category_id' => $category->id, 'name' => 'كنافة نابلسية', 'slug' => 'k-'.uniqid(), 'price' => 30, 'discount_price' => 25, 'is_active' => true]);
        Http::fake(['api.anthropic.com/*' => Http::response(['content' => [['type' => 'text', 'text' => "جربت اليوم كنافة حلويات البلد 😍\n#كنافة"]], 'stop_reason' => 'end_turn'])]);

        $this->post('/api/v1/me/promoter/caption', ['kind' => 'post', 'shop_id' => $shop->id, 'idea' => 'جربتها مع صحابي',
            'image' => UploadedFile::fake()->image('kunafa.jpg', 400, 300)], $auth)
            ->assertOk()->assertJsonPath('caption', "جربت اليوم كنافة حلويات البلد 😍\n#كنافة");

        Http::assertSent(function (HttpRequest $request) {
            $content = $request->data()['messages'][0]['content'];
            $text = collect($content)->firstWhere('type', 'text')['text'];

            return $content[0]['type'] === 'image' && $content[0]['source']['media_type'] === 'image/jpeg'
                && str_contains($text, 'حلويات البلد') && str_contains($text, 'كنافة نابلسية 25.00₪ (offer, was 30.00₪)')
                && str_contains($text, 'جربتها مع صحابي') && str_contains($request->data()['system'], 'first person');
        });
    }

    public function test_the_ai_writer_is_only_for_promoters_and_has_a_daily_limit(): void
    {
        config(['services.anthropic.key' => 'k']);
        Http::fake(['api.anthropic.com/*' => Http::response(['content' => [['type' => 'text', 'text' => 'نص']], 'stop_reason' => 'end_turn'])]);
        $customer = User::factory()->create(['role' => 'customer', 'is_active' => true]);
        [, $plain] = ApiToken::issue($customer);
        $this->postJson('/api/v1/me/promoter/caption', ['idea' => 'x'], ['Authorization' => 'Bearer '.$plain])->assertForbidden();

        [$profile, $auth] = $this->promoter();
        cache()->put('promoter_caption:'.$profile->id.':'.today()->toDateString(), 40, now()->endOfDay());
        $this->postJson('/api/v1/me/promoter/caption', ['idea' => 'x'], $auth)->assertStatus(429);

        config(['services.anthropic.key' => null]);
        $this->postJson('/api/v1/me/promoter/caption', ['idea' => 'x'], $auth)->assertStatus(503);
    }
    public function test_the_web_page_has_the_same_ai_writer_for_its_own_page_only(): void
    {
        config(['services.anthropic.key' => 'k']);
        Http::fake(['api.anthropic.com/*' => Http::response(['content' => [['type' => 'text', 'text' => "```\nتعالوا جربوا معي 😋\n```"]], 'stop_reason' => 'end_turn'])]);
        [$profile] = $this->promoter();
        $this->actingAs($profile->user)->get(route('promoter.manage', $profile))->assertOk()->assertSee('data-ai-write', false);
        $this->actingAs($profile->user)->get(route('promoters.show', $profile->slug))->assertOk()->assertSee('data-ai-write', false);

        $this->actingAs($profile->user)->postJson(route('promoter.caption', $profile), ['kind' => 'story', 'idea' => 'كنافة',
            'image' => UploadedFile::fake()->image('k.png', 200, 200)])->assertOk()->assertJsonPath('caption', 'تعالوا جربوا معي 😋');
        Http::assertSent(fn (HttpRequest $request) => $request->data()['messages'][0]['content'][0]['type'] === 'image'
            && str_contains($request->data()['messages'][0]['content'][1]['text'], 'Palestinian'));

        [$other] = $this->promoter();
        $this->actingAs($other->user)->postJson(route('promoter.caption', $profile), ['idea' => 'x'])->assertForbidden();
    }
}
