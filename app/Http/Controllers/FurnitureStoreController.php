<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Shop;
use App\Support\ShopTemplates;
use Illuminate\View\View;

class FurnitureStoreController extends Controller
{
    public function index(Shop $shop): View
    {
        abort_unless(
            $shop->is_active && ($shop->catalog_type === 'furniture_appliances' || $shop->home_section === 'home_furniture'),
            404
        );

        $shop->loadMissing('social');

        $categories = $shop->categories()
            ->where('is_active', true)
            ->with(['products' => fn ($query) => $query->where('is_active', true)->latest()])
            ->orderBy('name')
            ->get();

        $uncategorizedProducts = Product::query()
            ->where('shop_id', $shop->id)
            ->whereNull('category_id')
            ->where('is_active', true)
            ->latest()
            ->get();

        $showroomProducts = $categories->flatMap(fn ($category) => $category->products)
            ->merge($uncategorizedProducts)
            ->unique('id')
            ->take(5)
            ->values();

        $displayItems = $shop->advertisements()
            ->where('is_active', true)
            ->whereNotNull('media')
            ->where('media', '!=', '')
            ->orderBy('sort_order')
            ->latest()
            ->get();

        $template = ShopTemplates::active($shop, request());
        if (in_array($template, ['showroom', 'luxe'], true)) {
            $products = $categories->flatMap(fn ($category) => $category->products)->merge($uncategorizedProducts)->unique('id')->values();
            // The live 3D show belongs to the showroom; the luxe look opens with its film and shows the pieces below.
            $showcase = $template === 'showroom'
                ? ShopTemplates::pieces($shop, $products, (int) config('shop_templates.furniture_appliances.showroom.showcase', 3))
                : collect();
            $film = ShopTemplates::film($shop, $template);

            return view('front.templates.furniture_showroom', compact('shop', 'categories', 'uncategorizedProducts', 'products', 'showcase', 'film', 'template'));
        }

        return view('front.furniture_store', compact(
            'shop', 'categories', 'uncategorizedProducts', 'showroomProducts', 'displayItems'
        ));
    }

    /** The room planner: a 3D room of the customer's own size, to lay the shop's pieces out in, change them and order them together. */
    public function planner(Shop $shop): View
    {
        abort_unless(
            $shop->is_active && ($shop->catalog_type === 'furniture_appliances' || $shop->home_section === 'home_furniture'),
            404
        );
        // Only pieces with a 3D model can stand in the room.
        $products = Product::query()->where('shop_id', $shop->id)->where('is_active', true)->whereNotNull('model_3d')->where('model_3d', '!=', '')
            ->with('category')->orderBy('category_id')->latest()->get();

        return view('front.furniture_planner', compact('shop', 'products'));
    }

    /** The same pieces, placed in the customer's real room through the phone's camera (a trial of in-page AR on both phones). */
    public function live(Shop $shop): View
    {
        abort_unless(
            $shop->is_active && ($shop->catalog_type === 'furniture_appliances' || $shop->home_section === 'home_furniture'),
            404
        );
        $products = Product::query()->where('shop_id', $shop->id)->where('is_active', true)->whereNotNull('model_3d')->where('model_3d', '!=', '')
            ->with('category')->orderBy('category_id')->latest()->get();

        return view('front.furniture_live', compact('shop', 'products'));
    }
}
