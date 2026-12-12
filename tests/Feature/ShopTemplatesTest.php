<?php

namespace Tests\Feature;

use App\Models\{Category, Product, Shop, User};
use App\Services\Products\MealParts;
use App\Support\ShopTemplates;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** "شكل المحل": a shop picks the look of its public page; the look changes how things are shown, never what is sold. */
class ShopTemplatesTest extends TestCase
{
    use RefreshDatabase;

    private function restaurant(): array
    {
        $owner = User::factory()->create(['role' => 'shop_owner', 'is_active' => true]);
        $shop = Shop::create(['user_id' => $owner->id, 'name' => 'مطعم التجربة', 'slug' => 'r-'.uniqid(), 'catalog_type' => 'restaurant', 'is_active' => true, 'is_accepting_orders' => true]);
        $make = function (string $section, string $name, float $price, array $extra = []) use ($shop) {
            $category = Category::firstOrCreate(['shop_id' => $shop->id, 'name' => $section], ['slug' => 'c-'.uniqid(), 'is_active' => true]);

            return Product::create(['shop_id' => $shop->id, 'category_id' => $category->id, 'name' => $name, 'slug' => 'p-'.uniqid(), 'price' => $price, 'is_active' => true] + $extra);
        };
        $cola = $make('مشروبات', 'كولا', 6);
        $salad = $make('سلطات', 'سلطة يونانية', 22, ['main_image' => 'products/salad.jpg']);
        $burger = $make('برغر', 'برغر دجاج كرسبي', 39, ['discount_price' => 35]);
        app(MealParts::class)->confirm($burger, [['name' => 'خبز', 'layer' => 'bun_top'], ['name' => 'خس', 'layer' => 'lettuce', 'removable' => true],
            ['name' => 'دجاج', 'layer' => 'chicken'], ['name' => 'خبز', 'layer' => 'bun_bottom']], 'burger');

        return [$shop, $owner, $burger, $salad, $cola];
    }

    public function test_a_restaurant_wears_the_classic_look_until_it_picks_another(): void
    {
        [$shop] = $this->restaurant();

        $this->get(route('restaurant.menu', $shop))->assertOk()
            ->assertSee('data-template="classic"', false)->assertDontSee('id="nxShow"', false)->assertDontSee('templates/noir/noir.css', false);
    }

    public function test_the_preview_link_shows_another_look_without_saving_it(): void
    {
        [$shop, , $burger, $salad, $cola] = $this->restaurant();

        $html = $this->get(route('restaurant.menu', [$shop, 'template' => 'noir']))->assertOk()
            ->assertSee('data-template="noir"', false)->assertSee('id="nxShow"', false)
            ->assertSee('templates/noir/noir.css', false)->assertSee('templates/noir/noir.js', false)
            // A meal with a real photo leads; then the one that is put together on screen, with its parts and a headline.
            ->assertSee('data-nx-add="'.$burger->id.'"', false)->assertSee('مقرمش')->assertSee('data-meal=\'{"shape":"burger"', false)
            ->assertSee('data-nx-add="'.$salad->id.'"', false)
            // A meal with neither parts nor a photo has nothing to show there; it is still on the menu below.
            ->assertDontSee('data-nx-add="'.$cola->id.'"', false)->assertSee('كولا')
            ->getContent();
        $this->assertLessThan(strpos($html, 'data-nx-add="'.$burger->id.'"'), strpos($html, 'data-nx-add="'.$salad->id.'"'));

        $this->assertNull($shop->fresh()->template);
        // A look that doesn't exist is ignored, not an error.
        $this->get(route('restaurant.menu', [$shop, 'template' => 'nope']))->assertOk()->assertSee('data-template="classic"', false);
    }

    public function test_the_owner_picks_a_look_and_customers_see_it(): void
    {
        [$shop, $owner] = $this->restaurant();

        $this->actingAs($owner)->get(route('shop-templates.index', $shop))->assertOk()->assertSee('نوار')->assertSee('الكلاسيكي')->assertSee('template=noir', false);

        $this->actingAs($owner)->put(route('shop-templates.update', $shop), ['template' => 'noir'])->assertRedirect(route('shop-templates.index', $shop));
        $this->assertSame('noir', $shop->fresh()->template);
        auth()->logout();
        $this->get(route('restaurant.menu', $shop))->assertOk()->assertSee('data-template="noir"', false);
        // The visitor can still look at the other one for a visit.
        $this->get(route('restaurant.menu', [$shop, 'template' => 'classic']))->assertOk()->assertSee('data-template="classic"', false);

        // Back to the default look: stored as "nothing picked".
        $this->actingAs($owner)->put(route('shop-templates.update', $shop), ['template' => 'classic'])->assertRedirect();
        $this->assertNull($shop->fresh()->template);
    }

    public function test_only_the_shops_own_people_pick_its_look_and_only_from_its_looks(): void
    {
        [$shop, $owner] = $this->restaurant();
        [$other, $stranger] = $this->restaurant();

        $this->actingAs($stranger)->put(route('shop-templates.update', $shop), ['template' => 'noir'])->assertForbidden();
        $this->assertNull($shop->fresh()->template);

        $this->actingAs($owner)->put(route('shop-templates.update', $shop), ['template' => 'made-up'])->assertSessionHasErrors('template');
        $this->assertNull($shop->fresh()->template);

        // A kind of shop without looks yet: its page says so, and nothing can be saved.
        $clothesOwner = User::factory()->create(['role' => 'shop_owner', 'is_active' => true]);
        $clothes = Shop::create(['user_id' => $clothesOwner->id, 'name' => 'ملابس', 'slug' => 'c-'.uniqid(), 'catalog_type' => 'clothing', 'is_active' => true]);
        $this->actingAs($clothesOwner)->get(route('shop-templates.index', $clothes))->assertOk()->assertSee('لسا ما في أشكال إضافية');
        $this->actingAs($clothesOwner)->put(route('shop-templates.update', $clothes), ['template' => 'noir'])->assertNotFound();
    }

    public function test_showcase_headlines_fit_the_meal_and_never_repeat(): void
    {
        [$shop, , $burger, $salad] = $this->restaurant();
        $second = Product::create(['shop_id' => $shop->id, 'category_id' => $burger->category_id, 'name' => 'برغر كرسبي حار', 'slug' => 'p-'.uniqid(), 'price' => 41, 'is_active' => true, 'main_image' => 'products/b.jpg']);
        $products = Product::with('category')->whereIn('id', [$burger->id, $second->id, $salad->id])->orderBy('id')->get();

        $ar = ShopTemplates::headlines($shop, $products, 'ar');
        $this->assertSame(['مقرمش', 'من أول عضّة.'], $ar[$burger->id]);
        $this->assertSame(['معمول', 'ليشبّعك.'], $ar[$second->id]);
        $this->assertSame(['طازة', 'من الأرض.'], $ar[$salad->id]);
        $this->assertCount(3, array_unique(array_map(fn ($lines) => implode(' ', $lines), $ar)));
        $this->assertSame(['Made', 'to crunch.'], ShopTemplates::headlines($shop, $products, 'en')[$burger->id]);

        // The shop's own words win.
        $shop->update(['template_options' => ['headlines' => [$burger->id => ['ar' => ['أطيب', 'برغر بالبلد.']]]]]);
        $this->assertSame(['أطيب', 'برغر بالبلد.'], ShopTemplates::headlines($shop->fresh(), $products, 'ar')[$burger->id]);
    }
}
