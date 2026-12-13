<?php

namespace Tests\Feature;

use App\Models\{Category, FrontOrder, Product, Shop, User};
use App\Services\Assistant\CustomerAssistantTools;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Fulla remembers the customer's usual orders and can prepare a basket from one or several shops. */
class AssistantBasketTest extends TestCase
{
    use RefreshDatabase;

    private function shop(string $slug, string $type = 'restaurant'): array
    {
        $owner = User::factory()->create(['role' => 'shop_owner', 'is_active' => true]);
        $shop = Shop::create(['user_id' => $owner->id, 'name' => 'Shop '.$slug, 'slug' => $slug, 'catalog_type' => $type, 'is_active' => true, 'is_accepting_orders' => true]);
        $category = Category::create(['shop_id' => $shop->id, 'name' => 'Main', 'slug' => 'main-'.$slug, 'is_active' => true]);

        return [$shop, $category];
    }

    private function product(Shop $shop, Category $category, string $name, float $price, bool $active = true): Product
    {
        return Product::create(['shop_id' => $shop->id, 'category_id' => $category->id, 'name' => $name, 'slug' => 'p-'.uniqid(), 'price' => $price, 'quantity' => 5, 'rating' => 0, 'is_active' => $active]);
    }

    private function order(User $user, Shop $shop, string $number, array $items, string $status = 'completed'): FrontOrder
    {
        return FrontOrder::create(['shop_id' => $shop->id, 'user_id' => $user->id, 'order_number' => $number, 'customer_name' => 'Lina', 'customer_phone' => '0599000111',
            'items' => $items, 'subtotal' => 50, 'total' => 50, 'status' => $status]);
    }

    public function test_the_usuals_come_from_the_customers_own_orders_per_shop(): void
    {
        [$grill, $cat] = $this->shop('grill');
        $shawarma = $this->product($grill, $cat, 'شاورما', 20);
        $old = $this->product($grill, $cat, 'قديم', 5, false);
        $lina = User::factory()->create(['role' => 'customer', 'is_active' => true]);
        $other = User::factory()->create(['role' => 'customer', 'is_active' => true]);
        $this->order($lina, $grill, 'A-1', [['product_id' => $shawarma->id, 'name' => 'شاورما', 'qty' => 1], ['product_id' => $old->id, 'name' => 'قديم', 'qty' => 1]]);
        $this->order($lina, $grill, 'A-2', [['product_id' => $shawarma->id, 'name' => 'شاورما', 'qty' => 2]]);
        $this->order($lina, $grill, 'A-3', [['product_id' => $shawarma->id, 'name' => 'شاورما', 'qty' => 9]], 'cancelled');
        $this->order($other, $grill, 'B-1', [['product_id' => $shawarma->id, 'name' => 'شاورما', 'qty' => 5]]);

        $cards = [];
        $result = app(CustomerAssistantTools::class)->run('my_usuals', [], $lina, $cards);

        $this->assertCount(1, $result['shops']);
        $usual = $result['shops'][0];
        $this->assertSame(2, $usual['orders']);
        $this->assertSame('A-2', $usual['last_order']['number']);
        $this->assertSame(['شاورما', 2, 2, true], [$usual['items'][0]['name'], $usual['items'][0]['times'], $usual['items'][0]['usual_qty'], $usual['items'][0]['still_sold']]);
        $this->assertFalse(collect($usual['items'])->firstWhere('name', 'قديم')['still_sold']);
        $this->assertSame([], $cards);
    }

    public function test_a_basket_from_two_shops_is_prepared_but_not_ordered(): void
    {
        [$grill, $grillCat] = $this->shop('grill');
        [$sweets, $sweetsCat] = $this->shop('sweets', 'sweets');
        $shawarma = $this->product($grill, $grillCat, 'شاورما', 20);
        $knafeh = $this->product($sweets, $sweetsCat, 'كنافة', 15);
        $gone = $this->product($sweets, $sweetsCat, 'قطايف', 10, false);
        $lina = User::factory()->create(['role' => 'customer', 'is_active' => true]);

        $cards = [];
        $result = app(CustomerAssistantTools::class)->run('propose_basket', ['items' => [
            ['product_id' => $shawarma->id, 'qty' => 2], ['product_id' => $knafeh->id], ['product_id' => $gone->id],
        ]], $lina, $cards);

        $this->assertSame(2, $result['shops']);
        $this->assertCount(2, $result['ready']);
        $this->assertSame(['قطايف'], $result['skipped']);
        $this->assertSame(0, FrontOrder::count());

        $shown = CustomerAssistantTools::cardsFor($cards);
        $this->assertSame([$shawarma->id, $knafeh->id], collect($shown['basket']['lines'])->pluck('product.id')->all());
        $this->assertSame(2, $shown['basket']['lines'][0]['qty']);
        $this->assertSame($sweets->id, $shown['basket']['lines'][1]['shop']['id']);
        $this->assertSame(['قطايف'], $shown['basket']['skipped']);
    }

    public function test_repeating_an_order_works_only_for_the_customers_own_order_and_skips_custom_meals(): void
    {
        [$grill, $cat] = $this->shop('grill');
        $burger = $this->product($grill, $cat, 'برغر', 30);
        $lina = User::factory()->create(['role' => 'customer', 'is_active' => true]);
        $other = User::factory()->create(['role' => 'customer', 'is_active' => true]);
        $this->order($lina, $grill, 'A-1', [['product_id' => $burger->id, 'name' => 'برغر', 'qty' => 3], ['product_id' => $burger->id, 'name' => 'برغر مع إضافات', 'qty' => 1, 'addons' => ['جبنة']]]);
        $this->order($other, $grill, 'B-1', [['product_id' => $burger->id, 'name' => 'برغر', 'qty' => 1]]);
        $tools = app(CustomerAssistantTools::class);

        $cards = [];
        $this->assertArrayHasKey('error', $tools->run('propose_basket', ['order_number' => 'B-1'], $lina, $cards));
        $this->assertSame([], $cards);

        $result = $tools->run('propose_basket', ['order_number' => 'A-1'], $lina, $cards);
        $this->assertSame([['name' => 'برغر', 'qty' => 3, 'price' => 30.0, 'shop_id' => $grill->id]], $result['ready']);
        $this->assertSame(['برغر مع إضافات'], $result['skipped']);
        $this->assertSame([['qty' => 3, 'product_id' => $burger->id]], $cards['basket']['items']);

        // A second call in the same reply (another shop's item) adds to the same basket.
        [$sweets, $sweetsCat] = $this->shop('sweets', 'sweets');
        $knafeh = $this->product($sweets, $sweetsCat, 'كنافة', 15);
        $tools->run('propose_basket', ['items' => [['product_id' => $knafeh->id]]], $lina, $cards);
        $this->assertSame([$burger->id, $knafeh->id], array_column($cards['basket']['items'], 'product_id'));
        $this->assertSame(['برغر مع إضافات'], $cards['basket']['skipped']);
    }

    public function test_a_meal_goes_in_the_basket_with_its_size_drink_and_changes(): void
    {
        [$grill, $cat] = $this->shop('grill');
        $burger = $this->product($grill, $cat, 'برغر دجاج', 39);
        $burger->update(['discount_price' => 35, 'catalog_attributes' => [
            'meal_size_prices' => ['عادي:35', 'دبل:47'], 'addon_prices' => ['جبنة زيادة:3'], 'removable_ingredients' => ['بصل', 'مخلل'],
            'meal_choice_groups' => [
                ['id' => 'drink', 'name' => 'المشروب', 'min' => 1, 'max' => 1, 'allow_repeat' => false, 'source' => 'manual', 'options' => [['id' => 'cola', 'name' => 'كولا', 'price' => 0], ['id' => 'orange', 'name' => 'عصير برتقال', 'price' => 4]]],
                ['id' => 'sauce', 'name' => 'صوصات', 'min' => 0, 'max' => 2, 'allow_repeat' => false, 'source' => 'manual', 'options' => [['id' => 'garlic', 'name' => 'ثوم', 'price' => 0], ['id' => 'bbq', 'name' => 'باربكيو', 'price' => 1]]],
            ]]]);
        $lina = User::factory()->create(['role' => 'customer', 'is_active' => true]);
        $tools = app(CustomerAssistantTools::class);
        $tools->mealChanges = true;
        $tools->mealChoices = true;

        // Nothing goes in while the meal still needs its size and its drink: she is told what to ask.
        $cards = [];
        $asked = $tools->run('propose_basket', ['items' => [['product_id' => $burger->id, 'without' => ['البصل']]]], $lina, $cards);
        $this->assertArrayHasKey('error', $asked);
        $this->assertSame(['size', 'المشروب'], array_column($asked['missing'], 'choose'));
        $this->assertSame(['كولا', 'عصير برتقال (+4 ₪)'], $asked['missing'][1]['options']);
        $this->assertArrayNotHasKey('basket', $cards);

        // A drink the meal doesn't offer is not guessed.
        $wrong = $tools->run('propose_basket', ['items' => [['product_id' => $burger->id, 'size' => 'عادي', 'choices' => [['group' => 'المشروب', 'options' => ['سفن أب']]]]]], $lina, $cards);
        $this->assertArrayHasKey('offered', $wrong);

        // Said in the customer's words: "دبل، مع عصير برتقال وباربكيو، بدون بصل، وجبنة زيادة".
        $result = $tools->run('propose_basket', ['items' => [['product_id' => $burger->id, 'qty' => 2, 'size' => 'الدبل', 'without' => ['البصل'], 'extras' => ['جبنة'],
            'choices' => [['group' => 'مشروب', 'options' => ['عصير برتقال']], ['group' => 'الصوصات', 'options' => ['باربكيو']]]]]], $lina, $cards);
        $this->assertArrayNotHasKey('error', $result);
        // 47 (دبل) + 4 (عصير) + 1 (باربكيو) + 3 (جبنة)
        $this->assertSame(55.0, $result['ready'][0]['price']);
        $this->assertSame('دبل', $result['ready'][0]['size']);
        $this->assertSame('المشروب: 1× عصير برتقال | صوصات: 1× باربكيو', $result['ready'][0]['choices_label']);
        $item = $cards['basket']['items'][0];
        $this->assertSame([['group_id' => 'drink', 'options' => [['option_id' => 'orange', 'qty' => 1]]], ['group_id' => 'sauce', 'options' => [['option_id' => 'bbq', 'qty' => 1]]]], $item['choices']);

        // The card the website shows carries the same line, and the restaurant's own checkout takes it as it is.
        $shown = \App\Services\Basket\BasketLines::from($cards['basket']['items'], null, true, true, true)['lines'][0];
        $this->assertSame(20.0, $shown['extra']);
        $this->actingAs($lina)->postJson(route('customer-assistant.orders.restaurant', $grill), ['order_type' => 'pickup', 'customer_phone' => '0599000111',
            'items' => [['product_id' => $burger->id, 'qty' => $shown['qty'], 'size' => $shown['size'], 'excluded' => $shown['excluded'], 'addons' => $shown['addons'], 'choices' => $shown['choices']]]])
            ->assertOk();
        $order = FrontOrder::where('user_id', $lina->id)->latest('id')->first();
        $this->assertSame(110.0, (float) $order->subtotal);
        $this->assertSame(['بصل'], $order->items[0]['excluded']);
        $this->assertSame('عصير برتقال', $order->items[0]['choices'][0]['options'][0]['name']);

        // Asked "وين طلبي؟", she reads the order with everything on it, so she never doubts what was sent.
        $mine = $tools->run('my_orders', [], $lina, $cards)['orders'][0]['items'];
        $this->assertSame('2× برغر دجاج (دبل · المشروب: 1× عصير برتقال | صوصات: 1× باربكيو · بدون بصل · + جبنة زيادة)', $mine);

        // On the website she can also fill the meal's own options window, a bit at a time, by what the customer says.
        $cards = [];
        $this->assertNotContains('fill_meal', array_column(app(CustomerAssistantTools::class)->definitions(null), 'name'));
        $this->assertContains('fill_meal', array_column($tools->definitions(null), 'name'));
        $opened = $tools->run('fill_meal', ['product_id' => $burger->id], $lina, $cards);
        $this->assertSame(false, $opened['set']['add']);
        $this->assertStringContainsString('المشروب (كولا / عصير برتقال)', $opened['note']);
        $tools->run('fill_meal', ['product_id' => $burger->id, 'size' => 'الدبل', 'without' => ['المخلل'], 'put_back' => ['بصل'], 'extras' => ['جبنة'], 'choices' => [['group' => 'المشروب', 'options' => ['كولا']]]], $lina, $cards);
        $this->assertSame(['دبل', ['مخلل'], ['بصل'], ['جبنة زيادة']], [$cards['meal']['size'], $cards['meal']['without'], $cards['meal']['put_back'], $cards['meal']['extras']]);
        $this->assertSame([['group_id' => 'drink', 'options' => [['option_id' => 'cola', 'qty' => 1]]]], $cards['meal']['choices']);
        $this->assertArrayHasKey('not_offered', $tools->run('fill_meal', ['product_id' => $burger->id, 'without' => ['خس']], $lina, $cards));
        $tools->run('fill_meal', ['product_id' => $burger->id, 'add' => true], $lina, $cards);
        $shownMeal = CustomerAssistantTools::cardsFor($cards)['meal'];
        $this->assertTrue($shownMeal['add']);
        $this->assertSame('دبل', $shownMeal['size']);
        $this->assertStringEndsWith('/restaurants/grill?product='.$burger->id, $shownMeal['url']);

        // An account made without a phone gives it with its first order, and it is kept.
        $new = User::factory()->create(['role' => 'customer', 'is_active' => true, 'phone' => null]);
        $line = ['product_id' => $burger->id, 'qty' => 1, 'size' => 'عادي', 'choices' => $shown['choices']];
        $this->actingAs($new)->postJson(route('customer-assistant.orders.restaurant', $grill), ['order_type' => 'pickup', 'items' => [$line]])->assertStatus(422);
        $this->assertNull($new->fresh()->phone);
        $this->actingAs($new)->postJson(route('customer-assistant.orders.restaurant', $grill), ['order_type' => 'pickup', 'customer_phone' => '0599123456', 'items' => [$line]])->assertOk();
        $this->assertSame('0599123456', $new->fresh()->phone);

        // An app that doesn't take choices yet keeps the old way: such a meal is picked on its page.
        $tools->mealChoices = false;
        $cards = [];
        $old = $tools->run('propose_basket', ['order_number' => $order->order_number], $lina, $cards);
        $this->assertArrayHasKey('error', $old);
    }

    public function test_she_presses_and_fills_what_is_on_the_customers_screen_and_asks_before_sending(): void
    {
        $lina = User::factory()->create(['role' => 'customer', 'is_active' => true]);
        $tools = app(CustomerAssistantTools::class);
        // Without a screen to act on, the tool is not offered.
        $this->assertNotContains('do_on_page', array_column($tools->definitions(null), 'name'));
        $tools->controls = [
            'c1' => ['kind' => 'radio', 'label' => 'توصيل', 'state' => 'off', 'ask' => false],
            'c2' => ['kind' => 'text', 'label' => 'عنوان التوصيل', 'state' => '', 'ask' => false],
            'c3' => ['kind' => 'button', 'label' => 'اطلب من هالمحل · 64 ₪', 'state' => '', 'ask' => true],
            'c4' => ['kind' => 'checkbox', 'label' => 'بدون بصل', 'state' => 'off', 'ask' => false],
        ];
        $this->assertContains('do_on_page', array_column($tools->definitions(null), 'name'));

        $cards = [];
        $done = $tools->run('do_on_page', ['steps' => [['id' => 'c1', 'do' => 'press', 'say' => 'توصيل'], ['id' => 'c2', 'do' => 'type', 'value' => 'رام الله، شارع الإرسال']]], $lina, $cards);
        $this->assertArrayNotHasKey('error', $done);
        $this->assertSame([['id' => 'c1', 'do' => 'press', 'value' => '', 'say' => 'توصيل'], ['id' => 'c2', 'do' => 'type', 'value' => 'رام الله، شارع الإرسال', 'say' => '']], CustomerAssistantTools::cardsFor($cards)['acts']);

        // Not what is on the screen, the wrong way to use a control, and sending without a yes: none of them happen.
        $cards = [];
        $this->assertArrayHasKey('error', $tools->run('do_on_page', ['steps' => [['id' => 'c9', 'do' => 'press']]], $lina, $cards));
        $this->assertArrayHasKey('error', $tools->run('do_on_page', ['steps' => [['id' => 'c2', 'do' => 'press']]], $lina, $cards));
        $this->assertArrayHasKey('error', $tools->run('do_on_page', ['steps' => [['id' => 'c4', 'do' => 'type', 'value' => 'x']]], $lina, $cards));
        $this->assertArrayHasKey('error', $tools->run('do_on_page', ['steps' => [['id' => 'c1', 'do' => 'press'], ['id' => 'c3', 'do' => 'press']]], $lina, $cards));
        $this->assertArrayNotHasKey('acts', $cards);
        $this->assertArrayNotHasKey('error', $tools->run('do_on_page', ['steps' => [['id' => 'c3', 'do' => 'press']], 'customer_said_yes' => true], $lina, $cards));
        $this->assertSame('c3', $cards['acts'][0]['id']);
    }
}
