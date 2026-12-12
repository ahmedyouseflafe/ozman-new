<?php

namespace App\Console\Commands;

use App\Models\Product;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/**
 * Staging/local only: the demo restaurant's meals get real photos (free stock photos from Pexels, picked by hand),
 * so the looks that show a meal's own photo can be tried. A real restaurant uses photos of its own food.
 */
class DemoMealPhotos extends Command
{
    protected $signature = 'ozman:demo-meal-photos {--force : replace photos the demo meals already have}';

    protected $description = 'Give the demo restaurant\'s meals real stock photos (never on production)';

    /** Demo meal name => Pexels photo id. */
    private const PHOTOS = [
        'برغر لحمة دبل' => 34491414,
        'برغر دجاج كرسبي' => 31190336,
        'سلمون رول' => 11594189,
        'كاليفورنيا رول' => 4725574,
        'ساندويش سوشي مقلي' => 34303195,
        'عصير برتقال طازة' => 6412586,
    ];

    public function handle(): int
    {
        if (app()->environment('production')) {
            $this->error('This command never runs on production.');

            return self::FAILURE;
        }
        $done = 0;
        Product::whereHas('shop', fn ($q) => $q->where('slug', 'demo-restaurant'))->whereIn('name', array_keys(self::PHOTOS))->get()
            ->each(function (Product $product) use (&$done) {
                if (filled($product->main_image) && ! $this->option('force')) {
                    return;
                }
                $id = self::PHOTOS[$product->name];
                $response = Http::timeout(40)->get("https://images.pexels.com/photos/{$id}/pexels-photo-{$id}.jpeg", ['auto' => 'compress', 'cs' => 'tinysrgb', 'w' => 1200]);
                $bytes = $response->body();
                // Only a real JPEG is kept: an error page or anything else leaves the meal as it was.
                if ($response->failed() || ! str_starts_with($bytes, "\xFF\xD8\xFF") || strlen($bytes) > 3_000_000) {
                    $this->warn("No photo for {$product->name} ({$response->status()}).");

                    return;
                }
                $path = "products/demo-meals/{$id}.jpg";
                Storage::disk('public')->put($path, $bytes);
                $product->update(['main_image' => 'storage/'.$path]);
                $done++;
            });
        $this->info("Meal photos given: {$done}");

        return self::SUCCESS;
    }
}
