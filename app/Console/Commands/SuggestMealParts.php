<?php

namespace App\Console\Commands;

use App\Models\{Product, Shop};
use App\Services\Products\MealParts;
use Illuminate\Console\Command;

/**
 * Fulla suggests what is inside every meal that has no suggestion yet; each restaurant confirms on its "مكونات الوجبات"
 * page. --confirm-demo also confirms them for Ozman's demo shops, on staging/local copies only.
 */
class SuggestMealParts extends Command
{
    protected $signature = 'meals:suggest-parts {--shop= : one shop id} {--limit=200} {--confirm-demo} {--again : with --confirm-demo, take the demo meals apart again}';

    protected $description = 'Suggest the parts of restaurant meals (for the 3D meal); restaurants confirm them';

    public function handle(MealParts $parts): int
    {
        if (! filled(config('services.anthropic.key'))) {
            $this->warn('No AI key: nothing suggested.');

            return self::SUCCESS;
        }
        if ($this->option('confirm-demo') && app()->environment('production')) {
            $this->error('--confirm-demo never runs on production.');

            return self::FAILURE;
        }
        $limit = max(1, (int) $this->option('limit'));
        // With --confirm-demo only Ozman's demo restaurants are touched.
        $shops = $this->option('confirm-demo')
            ? Shop::where('catalog_type', 'restaurant')->where(fn ($s) => $s->where('slug', 'like', 'demo-%')->orWhere('slug', 'like', 'room-%'))->get()
            : collect([$this->option('shop') ? Shop::findOrFail((int) $this->option('shop')) : null]);
        if ($this->option('confirm-demo') && $this->option('again')) {
            Product::whereIn('shop_id', $shops->pluck('id'))->get()->each(function (Product $product) {
                $attributes = $product->catalog_attributes ?? [];
                unset($attributes['meal_parts'], $attributes['meal_shape'], $attributes['meal_parts_status']);
                $product->catalog_attributes = $attributes;
                $product->save();
            });
        }
        $products = $shops->flatMap(fn ($shop) => $parts->waiting($shop, $limit))->take($limit)->values();
        $done = $parts->suggest($products);
        $this->info("Suggested: {$done} of {$products->count()}");

        if ($this->option('confirm-demo')) {
            $confirmed = 0;
            Product::whereHas('shop', fn ($q) => $q->where(fn ($s) => $s->where('slug', 'like', 'demo-%')->orWhere('slug', 'like', 'room-%')))
                ->get()->each(function (Product $product) use ($parts, &$confirmed) {
                    $attributes = $product->catalog_attributes ?? [];
                    if (($attributes['meal_parts_status'] ?? null) === 'suggested') {
                        $parts->confirm($product, (array) $attributes['meal_parts'], (string) ($attributes['meal_shape'] ?? 'plate'));
                        $confirmed++;
                    }
                });
            $this->info("Confirmed for demo shops: {$confirmed}");
        }

        return self::SUCCESS;
    }
}
