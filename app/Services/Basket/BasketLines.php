<?php

namespace App\Services\Basket;

use App\Http\Controllers\Api\V1\Presenter;
use App\Models\Product;

/**
 * Turns remembered order items ({product_id, name, qty, variant_id, size, color, addons…}) into lines the app can put
 * straight in the basket. What can't be bought as it was (product gone, option gone, extras or meal choices that
 * have to be picked again) is listed by name as skipped.
 */
class BasketLines
{
    /**
     * @param  array<int, array<string, mixed>>  $items
     * @param  int|null  $shopId  only this shop's products (an old order is from one shop)
     * @return array{lines: array<int, array<string, mixed>>, skipped: array<int, string>}
     */
    /**
     * With $mealChanges, a meal can come with parts taken out ("excluded") and extras ("addons"), as long as the
     * restaurant still offers them; the line then carries them and the extras' price. Without it (an app that doesn't
     * know about them yet) such lines are skipped, never sent without the change.
     */
    public static function from(array $items, ?int $shopId = null, bool $withShop = false, bool $mealChanges = false): array
    {
        $ids = collect($items)->pluck('product_id')->filter()->map(fn ($id) => (int) $id)->unique()->all();
        $products = Product::with(['images', 'variants', 'shop'])->where('is_active', true)->whereIn('id', $ids)
            ->when($shopId, fn ($q) => $q->where('shop_id', $shopId))
            ->whereHas('shop', fn ($q) => $q->where('is_active', true))
            ->get()->keyBy('id');
        // Names of what can't be bought any more, for items that didn't carry their name (e.g. ids from the assistant).
        $names = Product::whereIn('id', array_diff($ids, $products->keys()->all()))->pluck('name', 'id');
        $lines = [];
        $skipped = [];
        foreach ($items as $item) {
            $product = $products->get((int) ($item['product_id'] ?? 0));
            $name = (string) ($item['name'] ?? $product?->name ?? $names[(int) ($item['product_id'] ?? 0)] ?? __('صنف'));
            $change = $product && $mealChanges ? self::mealChange($product, $item) : null;
            $custom = ! empty($item['choices']) || ((! empty($item['addons']) || ! empty($item['excluded'])) && $change === null);
            if (! $product || $custom) {
                $skipped[] = $name;
                continue;
            }
            $variantId = $item['variant_id'] ?? null;
            if ($variantId && ! $product->variants->where('is_active', true)->contains('id', (int) $variantId)) {
                $skipped[] = $name;
                continue;
            }
            $lines[] = array_filter([
                'product' => Presenter::product($product, true),
                'shop' => $withShop && $product->shop ? Presenter::shop($product->shop) : null,
                'url' => $withShop ? route('share.product', $product) : null,
                'qty' => max(1, min(50, (int) ($item['qty'] ?? 1))),
                'variant_id' => $variantId ? (int) $variantId : null,
                'size' => isset($item['size']) && $item['size'] !== '' ? (string) $item['size'] : null,
                'color' => isset($item['color']) && $item['color'] !== '' ? (string) $item['color'] : null,
                'excluded' => $change['excluded'] ?? null ?: null,
                'addons' => $change['addons'] ?? null ?: null,
                'extra' => ! empty($change['extra']) ? $change['extra'] : null,
            ], fn ($v) => $v !== null);
        }

        return ['lines' => $lines, 'skipped' => $skipped];
    }

    /** The meal's taken-out parts and extras, if the restaurant still offers all of them; null otherwise. */
    public static function mealChange(Product $product, array $item): ?array
    {
        $attributes = $product->catalog_attributes ?? [];
        $removable = collect($attributes['removable_ingredients'] ?? [])->map(fn ($n) => trim((string) $n))->filter();
        $prices = collect($attributes['addon_prices'] ?? [])->mapWithKeys(function ($value) {
            [$name, $price] = array_pad(explode(':', (string) $value, 2), 2, null);

            return trim((string) $name) !== '' && is_numeric($price) ? [trim($name) => max(0, (float) $price)] : [];
        });
        $excluded = collect((array) ($item['excluded'] ?? []))->map(fn ($n) => trim((string) $n))->filter()->unique()->values();
        $addons = collect((array) ($item['addons'] ?? []))->map(fn ($n) => trim((string) $n))->filter()->unique()->values();
        if ($excluded->diff($removable)->isNotEmpty() || $addons->reject(fn ($n) => $prices->has($n))->isNotEmpty()) {
            return null;
        }

        return ['excluded' => $excluded->all(), 'addons' => $addons->all(), 'extra' => round($addons->sum(fn ($n) => $prices[$n]), 2)];
    }
}
