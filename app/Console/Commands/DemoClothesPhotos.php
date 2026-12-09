<?php

namespace App\Console\Commands;

use App\Models\Product;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/** Staging/local only: demo clothing items without a photo get a fitting test photo, so the 3D hangers can be tried. */
class DemoClothesPhotos extends Command
{
    protected $signature = 'ozman:demo-clothes-photos';

    protected $description = 'Give demo clothing items without a photo a test photo (never on production)';

    public function handle(): int
    {
        if (app()->environment('production')) {
            $this->error('This command never runs on production.');

            return self::FAILURE;
        }
        $kinds = ['jacket' => '/جاكيت|جاكت|معطف|كبوت|jacket|coat/iu', 'shoe' => '/حذاء|بوط|صندل|كوتش|shoe|boot/iu', 'cap' => '/كاب|قبع|طاقي|cap|hat/iu', 'pants' => '/بنطلون|بنطال|جينز|شورت|pants|jeans/iu'];
        $count = [];
        $done = 0;
        Product::whereHas('shop', fn ($q) => $q->where('catalog_type', 'clothing')->where('slug', 'like', 'demo-%'))->orderBy('id')->get()
            ->each(function (Product $product) use ($kinds, &$count, &$done) {
                if (filled($product->main_image) && ! str_contains((string) $product->main_image, 'logo')) {
                    return;
                }
                $kind = collect($kinds)->search(fn ($re) => preg_match($re, $product->name)) ?: 'shirt';
                $n = ($count[$kind] = ($count[$kind] ?? -1) + 1) % (in_array($kind, ['shoe', 'cap', 'pants'], true) ? 4 : 8);
                $path = "products/demo-clothing/{$kind}-{$n}.jpg";
                Storage::disk('public')->put($path, file_get_contents(resource_path("demo/clothes/{$kind}-{$n}.jpg")));
                $product->update(['main_image' => 'storage/'.$path]);
                $done++;
            });
        $this->info("Photos given: {$done}");

        return self::SUCCESS;
    }
}
