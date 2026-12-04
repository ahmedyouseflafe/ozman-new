<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Api\V1\Presenter;
use App\Models\{Category, Product, Shop};
use App\Services\Product3d;
use Illuminate\View\View;

/**
 * A shop as a room you walk into (3D): its sections are bays along a hall, the products hang on the walls with their
 * prices, and products that have a 3D model stand on a pedestal. Fulla the robot walks the customer to a product.
 */
class ShopRoomController extends Controller
{
    private const SECTIONS = 8;
    private const PER_SECTION = 10;

    public function show(Shop $shop, Product3d $models): View
    {
        abort_unless($shop->is_active, 404);

        $products = Product::with('category:id,name,name_translations')->where('shop_id', $shop->id)->where('is_active', true)
            ->withCount(['variants as active_variants_count' => fn ($q) => $q->where('is_active', true)])
            ->orderByDesc('is_featured')->orderByDesc('views')->limit(self::SECTIONS * self::PER_SECTION * 2)->get();

        $row = fn (Product $p) => Presenter::product($p) + [
            'url' => route('share.product', $p),
            'has_options' => $p->active_variants_count > 0,
            'model' => $p->model_3d ? $models->url($p->model_3d) : null,
            'model_size' => $p->model_3d ? $p->model_3d_size : null,
        ];

        // Offers first (like a shop window), then one bay per section, the fullest first.
        $offers = $products->filter(fn ($p) => $p->discount_price > 0 && $p->discount_price < $p->price)->take(self::PER_SECTION);
        $sections = collect();
        if ($offers->count() >= 2) {
            $sections->push(['name' => __('العروض'), 'products' => $offers->map($row)->values()]);
        }
        $products->groupBy('category_id')->sortByDesc(fn ($group) => $group->count())->take(self::SECTIONS - $sections->count())
            ->each(function ($group) use ($sections, $row) {
                $category = $group->first()->category;
                $sections->push(['name' => $category instanceof Category ? $category->localized('name') : __('منتجات'),
                    'products' => $group->take(self::PER_SECTION)->map($row)->values()]);
            });

        return view('front.shop_room', [
            'shop' => $shop,
            'room' => ['shop' => Presenter::shop($shop) + ['url' => $shop->publicUrl()], 'sections' => $sections->values()],
            'modelViewer' => asset('vendor/model-viewer/model-viewer.min.js'),
            'welcome' => match ($shop->catalog_type) {
                'restaurant' => __('تفضّل… الطاولة جاهزة والمنيو عالحيط'),
                'sweets' => __('تفضّل… شمّ ريحة الحلو'),
                'krembo' => __('تفضّل… عالم الكريمبو'),
                'clothing' => __('تفضّل… شوف التشكيلة الجديدة'),
                'cosmetics' => __('تفضّلي… جرّبي وتدلّلي'),
                'electronics' => __('تفضّل… أحدث الأجهزة قدامك'),
                'furniture_appliances' => __('تفضّل… تخيّل بيتك هيك'),
                'dental' => __('تفضّل… ابتسامتك بتهمّنا'),
                default => __('تفضّل… فوت وتطلّع حواليك'),
            },
            'text' => ['added' => __('انضاف لسلة فُلّة ✓'), 'options' => __('إله مقاسات أو خيارات: اختار من صفحته.'),
                'noBasket' => __('سجّل دخول عشان تضيف للسلة.'), 'placeholder' => __('منتج'),
                'see3d' => __('شوفه 3D'), 'hide3d' => __('سكّر الـ3D'), 'placeHome' => __('📷 حطّه ببيتك'),
                'phoneOnly' => __('لفّه بإصبعك. لتحطه ببيتك بالكاميرا افتح هالصفحة من تلفونك.'), 'loading3d' => __('عم نجهّز الـ3D…')],

        ]);
    }
}
