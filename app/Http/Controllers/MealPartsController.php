<?php

namespace App\Http\Controllers;

use App\Models\{Product, Shop};
use App\Services\Products\MealParts;
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** "مكونات الوجبات": the restaurant checks what Fulla thinks is inside each meal, fixes it, and confirms it. */
class MealPartsController extends Controller
{
    public const LAYER_LABELS = [
        'bun_top' => 'خبز فوق', 'bun_bottom' => 'خبز تحت', 'bread' => 'خبز / توست', 'wrap' => 'خبز صاج / تورتيلا', 'dough' => 'عجينة',
        'patty' => 'قطعة لحمة', 'chicken' => 'دجاج', 'falafel' => 'فلافل', 'meat' => 'لحمة', 'fish' => 'سمك', 'cheese' => 'جبنة',
        'lettuce' => 'خس', 'tomato' => 'بندورة', 'onion' => 'بصل', 'pickle' => 'مخلل', 'sauce' => 'صوص', 'egg' => 'بيض', 'bacon' => 'شرائح لحمة',
        'mushroom' => 'فطر', 'pepper' => 'فلفل', 'olive' => 'زيتون', 'corn' => 'ذرة', 'fries' => 'بطاطا مقلية', 'rice' => 'أرز', 'salad' => 'سلطة',
        'potato' => 'بطاطا', 'cream' => 'كريمة', 'fruit' => 'فواكه', 'nuts' => 'مكسرات', 'other' => 'إشي ثاني',
    ];

    public const SHAPE_LABELS = ['burger' => 'برغر', 'sandwich' => 'سندويشة / توست', 'wrap' => 'ساندويش ملفوف', 'pizza' => 'بيتزا',
        'plate' => 'صحن', 'bowl' => 'زبدية / سلطة', 'dessert' => 'حلو'];

    public function index(Request $request, Shop $shop): View
    {
        $this->authorizeShop($request, $shop);
        $tab = in_array($request->query('tab'), ['suggested', 'confirmed', 'none'], true) ? $request->query('tab') : 'suggested';
        $products = Product::where('shop_id', $shop->id)->where('is_active', true)->with('images')->orderBy('name')->get();
        $status = fn (Product $p) => ($p->catalog_attributes ?? [])['meal_parts_status'] ?? 'waiting';
        $groups = $products->groupBy($status);

        return view('admin.meal_parts.index', [
            'shop' => $shop,
            'tab' => $tab,
            'meals' => $groups->get($tab, collect())->values(),
            'counts' => ['suggested' => $groups->get('suggested', collect())->count(), 'confirmed' => $groups->get('confirmed', collect())->count(),
                'none' => $groups->get('none', collect())->count(), 'waiting' => $groups->get('waiting', collect())->count()],
            'layers' => self::LAYER_LABELS,
            'shapes' => self::SHAPE_LABELS,
        ]);
    }

    public function update(Request $request, Shop $shop, Product $product, MealParts $meals): RedirectResponse
    {
        $this->authorizeShop($request, $shop);
        abort_unless($product->shop_id === $shop->id, 404);
        $data = $request->validate([
            'action' => ['required', Rule::in(['confirm', 'none'])],
            'shape' => ['nullable', Rule::in(MealParts::SHAPES)],
            'parts' => ['nullable', 'array', 'max:'.MealParts::MAX_PARTS],
            'parts.*.name' => ['nullable', 'string', 'max:60', 'not_regex:/[,:]/'],
            'parts.*.layer' => ['nullable', Rule::in(MealParts::LAYERS)],
            'parts.*.removable' => ['nullable', 'boolean'],
        ], ['parts.*.name.not_regex' => __('اسم المكوّن ما بينفع يكون فيه فاصلة أو نقطتين.')]);
        if ($data['action'] === 'none') {
            $meals->confirm($product, [], 'plate');

            return back()->with('status', __('تمام، «:name» بدون مكونات.', ['name' => $product->name]));
        }
        $parts = collect($data['parts'] ?? [])->filter(fn ($p) => filled($p['name'] ?? null))->values()->all();
        if (! $parts) {
            return back()->withErrors(['parts' => __('ضيف مكوّن واحد على الأقل، أو اختار «مش وجبة».')]);
        }
        $meals->confirm($product, $parts, $data['shape'] ?? 'plate');

        return back()->with('status', __('تمام، الزباين صاروا يشوفوا «:name» بالـ3D ويشيلوا اللي ما بدهم إياه.', ['name' => $product->name]));
    }

    /** Fulla suggests the parts of meals that have none yet (a few at a time, so the page answers quickly). */
    public function suggest(Request $request, Shop $shop, MealParts $meals): RedirectResponse
    {
        $this->authorizeShop($request, $shop);
        if (! filled(config('services.anthropic.key'))) {
            return back()->withErrors(['parts' => __('الاقتراح مش متاح هلقيت.')]);
        }
        $done = $meals->suggest($meals->waiting($shop, 16));

        return redirect()->route('meal-parts.index', [$shop, 'tab' => 'suggested'])
            ->with('status', $done ? __('فُلّة فصّلت :n وجبات، راجعها وأكّدها.', ['n' => $done]) : __('ما قدرت أقترح هلقيت، جرّب كمان شوي.'));
    }

    public function confirmAll(Request $request, Shop $shop, MealParts $meals): RedirectResponse
    {
        $this->authorizeShop($request, $shop);
        $count = 0;
        Product::where('shop_id', $shop->id)->get()->each(function (Product $product) use ($meals, &$count) {
            $attributes = $product->catalog_attributes ?? [];
            if (($attributes['meal_parts_status'] ?? null) === 'suggested') {
                $meals->confirm($product, (array) ($attributes['meal_parts'] ?? []), (string) ($attributes['meal_shape'] ?? 'plate'));
                $count++;
            }
        });

        return redirect()->route('meal-parts.index', [$shop, 'tab' => 'confirmed'])->with('status', __('تأكّدت :n وجبات.', ['n' => $count]));
    }

    /**
     * The meal in 3D on its own page, for the app. ?mode=thumb draws a small turning picture (the basket);
     * otherwise parts can be tapped out, and the app is told which (OzmanApp channel). ?removed=a,b starts without them.
     */
    public function view3d(Request $request, Product $product)
    {
        $meal = $product->is_active ? MealParts::forCustomers($product) : null;
        abort_unless($meal, 404);
        $lang = in_array($request->query('lang'), ['ar', 'he', 'en'], true) ? $request->query('lang') : 'ar';
        $labels = [
            'ar' => ['without' => 'بدون', 'back' => 'رجّعت', 'core' => 'هاد أساسي بالوجبة', 'hint' => 'اكبس على أي مكوّن لتشيله'],
            'he' => ['without' => 'בלי', 'back' => 'החזרתי', 'core' => 'זה חלק בסיסי במנה', 'hint' => 'הקישו על רכיב כדי להוריד אותו'],
            'en' => ['without' => 'Without', 'back' => 'Back in:', 'core' => 'this is part of the meal', 'hint' => 'Tap any part to take it out'],
        ][$lang];
        $removed = collect(explode(',', (string) $request->query('removed')))->map(fn ($n) => trim($n))->filter()->values()->all();

        return response()->view('front.meal_3d', [
            'meal' => $meal, 'labels' => $labels, 'lang' => $lang, 'removed' => $removed,
            'thumb' => $request->query('mode') === 'thumb', 'name' => $product->name,
        ])->header('Cache-Control', 'public, max-age=300');
    }

    private function authorizeShop(Request $request, Shop $shop): void
    {
        $user = $request->user();
        abort_unless($user && ($user->isSuperAdmin() || in_array($shop->id, $user->accessibleShopIds(), true)), 403);
        abort_unless($shop->catalog_type === 'restaurant', 404);
    }
}
