<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Shop;
use App\Services\FrontOrderPricing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Ozman's own drinks, as a shop of their own on the platform: a wholesale page for shop owners. Anyone can see the
 * drinks and who distributes them; wholesale prices and ordering are for a signed-in shop, whose order goes to the
 * distributor that shop is linked to, through the same order path as the rest of the catalogue.
 */
class OzmanDrinksController extends Controller
{
    public function show(Request $request, FrontOrderPricing $pricing): View
    {
        $shop = $this->drinksShop();
        $merchant = $this->merchantShop($request);
        $distributor = $merchant ? ($merchant->distributor ?: $merchant->distributorMarketer?->distributor) : null;
        // The platform's admin sees the page as a shop would, without being able to order.
        $preview = ! $merchant && (bool) $request->user()?->isSuperAdmin();
        $seesPrices = $merchant !== null || $preview;

        $categories = $shop->categories()
            ->where('is_active', true)
            ->whereNull('agent_id')
            ->with(['products' => fn ($query) => $query->where('is_active', true)->whereNull('agent_id')->orderBy('name')])
            ->orderBy('name')
            ->get()
            ->filter(fn ($category) => $category->products->isNotEmpty())
            ->values();

        // What each drink is sold by. Prices leave the server only for a shop (or the admin's preview).
        $units = [];
        foreach ($categories->flatMap->products as $product) {
            foreach (FrontOrderPricing::UNIT_KEYS as $key) {
                $price = $pricing->unitPrice($product, $key, true);
                if ($price === null) {
                    continue;
                }
                $units[$product->id][] = ['key' => $key, 'price' => $seesPrices ? $price : null];
            }
        }

        $agents = $shop->agents()->where('is_active', true)->orderBy('name')->get();
        $distributors = $shop->distributors()->where('is_active', true)
            ->where(fn ($query) => $query->whereNull('agent_id')->orWhereHas('agent', fn ($agent) => $agent->where('shop_id', $shop->id)->where('is_active', true)))
            ->orderBy('name')
            ->get();

        return view('front.ozman_drinks', [
            'shop' => $shop,
            'categories' => $categories,
            'units' => $units,
            'agents' => $agents,
            'distributors' => $distributors,
            'merchant' => $merchant,
            'merchantDistributor' => $distributor?->is_active ? $distributor : null,
            'preview' => $preview,
            'seesPrices' => $seesPrices,
        ]);
    }

    /** What a basket costs, counted by the server with the shop's prices and today's offers. Places nothing. */
    public function quote(Request $request, FrontOrderPricing $pricing): JsonResponse
    {
        $shop = $this->drinksShop();
        abort_unless($this->merchantShop($request) || $request->user()?->isSuperAdmin(), 403);

        $data = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.product_id' => ['required', 'integer', 'min:1'],
            'items.*.unit_key' => ['required', 'string', 'in:'.implode(',', FrontOrderPricing::UNIT_KEYS)],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:10000'],
        ]);

        $own = Product::query()->where('shop_id', $shop->id)->whereIn('id', collect($data['items'])->pluck('product_id'))->pluck('id')->all();
        abort_unless(count(array_unique(array_column($data['items'], 'product_id'))) === count($own), 422, __('أحد الأصناف ليس من مشروبات Ozman.'));

        $priced = $pricing->price($data['items'], true);

        return response()->json([
            'subtotal' => (float) $priced['subtotal'],
            'discount' => (float) $priced['discount'],
            'total' => (float) $priced['total'],
            'lines' => collect($priced['items'])->map(fn ($line) => [
                'product_id' => (int) ($line['product_id'] ?? 0),
                'unit_key' => $line['unit_key'] ?? null,
                'qty' => (int) ($line['qty'] ?? 0),
                'line_total' => (float) ($line['line_total'] ?? $line['total'] ?? 0),
            ])->values(),
        ]);
    }

    private function drinksShop(): Shop
    {
        return Shop::query()->where('slug', 'ozman')->where('is_active', true)->firstOrFail();
    }

    /** The signed-in owner's shop, picked the same way the order itself picks it. */
    private function merchantShop(Request $request): ?Shop
    {
        $user = $request->user();
        if (! $user?->isShopOwner()) {
            return null;
        }
        $with = ['distributor', 'distributorMarketer.distributor'];

        return $user->shops()->whereKey((int) $request->session()->get('merchant_shop_id'))->where('is_active', true)->with($with)->first()
            ?: $user->shops()->where('is_active', true)->with($with)->first();
    }
}
