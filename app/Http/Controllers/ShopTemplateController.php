<?php

namespace App\Http\Controllers;

use App\Models\Shop;
use App\Support\ShopTemplates;
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** "شكل المحل": the shop picks the look of its public page from the looks made for its kind of shop. */
class ShopTemplateController extends Controller
{
    public function index(Shop $shop): View
    {
        $this->authorizeShopAccess($shop);

        return view('admin.shop_templates.index', [
            'shop' => $shop,
            'templates' => ShopTemplates::for($shop),
            'current' => ShopTemplates::active($shop),
        ]);
    }

    public function update(Request $request, Shop $shop): RedirectResponse
    {
        $this->authorizeShopAccess($shop);
        $templates = ShopTemplates::for($shop);
        abort_if($templates === [], 404);

        $data = $request->validate(['template' => ['required', 'string', Rule::in(array_keys($templates))]]);
        // The first look is the default: it is stored as "nothing picked", so a shop that never chose keeps following it.
        $shop->update(['template' => $data['template'] === ShopTemplates::default($shop) ? null : $data['template']]);

        return redirect()->route('shop-templates.index', $shop)
            ->with('status', __('صار شكل صفحتك: :name', ['name' => __($templates[$data['template']]['name'])]));
    }
}
