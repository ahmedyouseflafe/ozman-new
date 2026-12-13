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
    public static function from(array $items, ?int $shopId = null, bool $withShop = false, bool $mealChanges = false, bool $mealChoices = false): array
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
            // A basket that takes meals as ordered (size, required choices, parts out, extras): the line is kept only
            // when all of it is still offered. One that doesn't skips any meal that came with choices or changes.
            // ($mealChoices: the basket also takes a meal's size and its groups' choices; else a meal with choices is skipped.)
            $whole = $mealChanges && $mealChoices;
            $change = $product && $mealChanges ? ($whole ? self::mealOrder($product, $item) : self::mealChange($product, $item)) : null;
            $custom = $whole ? $change === null : (! empty($item['choices']) || ((! empty($item['addons']) || ! empty($item['excluded'])) && $change === null));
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
                'size' => $change && array_key_exists('size', $change) ? $change['size'] : (isset($item['size']) && $item['size'] !== '' ? (string) $item['size'] : null),
                'color' => isset($item['color']) && $item['color'] !== '' ? (string) $item['color'] : null,
                'excluded' => $change['excluded'] ?? null ?: null,
                'addons' => $change['addons'] ?? null ?: null,
                'choices' => $change['choices'] ?? null ?: null,
                'choices_label' => $change['choices_label'] ?? null ?: null,
                'extra' => ! empty($change['extra']) ? $change['extra'] : null,
            ], fn ($v) => $v !== null);
        }

        return ['lines' => $lines, 'skipped' => $skipped];
    }

    /**
     * A meal as it was asked for, checked against what the restaurant offers now: its size (when the meal has sizes),
     * the choices each of its groups needs (a drink, sauces…), parts left out and extras. Null when any of it is
     * not offered, or a group that needs a choice has none: such a meal is picked again on its page.
     * "extra" is what all of it adds to (or takes from) the meal's listed price.
     */
    public static function mealOrder(Product $product, array $item): ?array
    {
        $change = self::mealChange($product, $item);
        if ($change === null) {
            return null;
        }
        $attributes = $product->catalog_attributes ?? [];
        $sizes = collect($attributes['meal_size_prices'] ?? [])->mapWithKeys(function ($value) {
            [$name, $price] = array_pad(explode(':', (string) $value, 2), 2, null);

            return trim((string) $name) !== '' && is_numeric($price) ? [trim($name) => max(0, (float) $price)] : [];
        });
        $extra = (float) $change['extra'];
        if ($sizes->isNotEmpty()) {
            $size = trim((string) ($item['size'] ?? ''));
            if ($size !== '' && ! $sizes->has($size)) {
                return null;
            }
            $change['size'] = $size !== '' ? $size : null;
            if ($size !== '') {
                $extra += $sizes[$size] - (float) ($product->discount_price ?: $product->price);
            }
        }
        $service = app(\App\Services\MealChoiceService::class);
        $groups = $service->forProduct($product);
        if ($groups || ! empty($item['choices'])) {
            // Asked for by ids, or as an old order kept them (with names and prices): both become ids and counts.
            $selections = collect((array) ($item['choices'] ?? []))->filter(fn ($g) => is_array($g) && filled($g['group_id'] ?? null))
                ->map(fn ($g) => ['group_id' => (string) $g['group_id'], 'options' => collect((array) ($g['options'] ?? []))->filter(fn ($o) => is_array($o))
                    ->map(fn ($o) => ['option_id' => (string) ($o['option_id'] ?? $o['id'] ?? ''), 'qty' => max(1, (int) ($o['qty'] ?? 1))])->values()->all()])->values()->all();
            try {
                $resolved = $service->resolve($groups, $selections);
            } catch (\Illuminate\Validation\ValidationException) {
                return null;
            }
            $change['choices'] = collect($resolved['groups'])->map(fn ($g) => ['group_id' => $g['group_id'],
                'options' => collect($g['options'])->map(fn ($o) => ['option_id' => $o['id'], 'qty' => $o['qty']])->all()])->all();
            $change['choices_label'] = $resolved['groups'] ? \App\Services\MealChoiceService::summary($resolved['groups']) : null;
            $extra += (float) $resolved['extra'];
        }
        $change['extra'] = round($extra, 2);

        return $change;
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
