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

    /** Demo meal name => a cut-out photo kept in resources/demo/meals (white background), used instead of the stock photo. */
    private const CUTOUTS = [
        'برغر دجاج كرسبي' => 'chicken-burger-cut.jpg',
    ];

    /** Demo meal name => a folder in resources/demo/meals with the meal's photo cut into its parts (layers.json + one picture each). */
    private const LAYERS = [
        'برغر دجاج كرسبي' => 'chicken-burger-layers',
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
                if ($file = self::CUTOUTS[$product->name] ?? null) {
                    $path = 'products/demo-meals/'.$file;
                    // A cut-out replaces the stock photo this command gave before, never a photo someone else put there.
                    if (blank($product->main_image) || str_starts_with((string) $product->main_image, 'storage/products/demo-meals/') || $this->option('force')) {
                        if ($product->main_image !== 'storage/'.$path) {
                            Storage::disk('public')->put($path, file_get_contents(resource_path('demo/meals/'.$file)));
                            $product->update(['main_image' => 'storage/'.$path]);
                            $done++;
                        }
                    }

                    return;
                }
                if (filled($product->main_image) && ! $this->option('force')) {
                    return;
                }
                $id = self::PHOTOS[$product->name];
                try {
                    $response = Http::timeout(40)->get("https://images.pexels.com/photos/{$id}/pexels-photo-{$id}.jpeg", ['auto' => 'compress', 'cs' => 'tinysrgb', 'w' => 1200]);
                } catch (\Throwable $e) {
                    $this->warn("No photo for {$product->name}: the photo site could not be reached.");

                    return;
                }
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
        foreach (self::LAYERS as $name => $folder) {
            $cut = json_decode(file_get_contents(resource_path("demo/meals/{$folder}/layers.json")), true);
            foreach ($cut['layers'] as &$layer) {
                $path = "products/demo-meals/{$folder}/{$layer['file']}";
                Storage::disk('public')->put($path, file_get_contents(resource_path("demo/meals/{$folder}/{$layer['file']}")));
                // The address changes with the picture, so a browser never keeps an older cut of the same part.
                $layer = ['src' => 'storage/'.$path.'?v='.substr(md5_file(resource_path("demo/meals/{$folder}/{$layer['file']}")), 0, 8)] + \Illuminate\Support\Arr::except($layer, 'file');
            }
            unset($layer);
            if ($file = $cut['whole']['file'] ?? null) {
                $path = "products/demo-meals/{$folder}/{$file}";
                Storage::disk('public')->put($path, file_get_contents(resource_path("demo/meals/{$folder}/{$file}")));
                $cut['whole'] = ['src' => 'storage/'.$path.'?v='.substr(md5_file(resource_path("demo/meals/{$folder}/{$file}")), 0, 8)] + \Illuminate\Support\Arr::except($cut['whole'], 'file');
            }
            $given = Product::whereHas('shop', fn ($q) => $q->where('slug', 'demo-restaurant'))->where('name', $name)->get()->each->update(['photo_layers' => $cut])->count();
            $this->info("Meals cut into parts: {$given}");
        }
        // The demo restaurant wears the new look, so every link to it (the assistant's too) shows it.
        \App\Models\Shop::where('slug', 'demo-restaurant')->whereNull('template')->update(['template' => 'noir']);
        $this->info("Meal photos given: {$done}");

        return self::SUCCESS;
    }
}
