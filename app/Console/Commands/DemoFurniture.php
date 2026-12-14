<?php

namespace App\Console\Commands;

use App\Models\Category;
use App\Models\Product;
use App\Models\Shop;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/**
 * Staging/local only: the demo furniture shop gets pieces with real 3D models (free Khronos glTF samples, CC BY 4.0,
 * Wayfair / Darmstadt Graphics Group / Polyhaven), a photo of each made from its own model, real sizes and colours,
 * and wears the "showroom" look. A real shop uses models of its own pieces.
 */
class DemoFurniture extends Command
{
    protected $signature = 'ozman:demo-furniture {--force : fetch the models and replace the photos again}';

    protected $description = 'Give the demo furniture shop 3D pieces and the showroom look (never on production)';

    private const SOURCE = 'https://raw.githubusercontent.com/KhronosGroup/glTF-Sample-Assets/main/Models/%1$s/glTF-Binary/%1$s.glb';

    /** Demo piece name => [section, price, offer price, sample model, photo, size in cm (w, d, h), material, words, colours]. */
    private const PIECES = [
        'كنبة ثلاث مقاعد' => ['كراسي وكنب', 2200, null, 'GlamVelvetSofa', 'velvet-sofa', [219, 102, 79], 'مخمل · أرجل معدن',
            'كنبة منحنية بمخمل ناعم، بتلمّ القعدة وبتعطي الصالون شكل.', [
                ['variant' => 'Navy', 'name' => 'كحلي', 'hex' => '#213a7c'], ['variant' => 'Champagne', 'name' => 'شامبين', 'hex' => '#cdbb9c'],
                ['variant' => 'Gray', 'name' => 'رمادي', 'hex' => '#8b8e93'], ['variant' => 'Black', 'name' => 'أسود', 'hex' => '#1c1c1e'],
                ['variant' => 'Pale Pink', 'name' => 'وردي فاتح', 'hex' => '#e3b9b3'],
            ]],
        'كرسي صالون مخمل' => ['كراسي وكنب', 450, 399, 'SheenChair', 'velvet-chair', [83, 57, 69], 'مخمل · خشب جوز',
            'كرسي واطي بظهر مبطّن وأرجل خشب، لزاوية القراءة أو جنب الكنبة.', [
                ['variant' => 'Mango Velvet', 'name' => 'مانجو', 'hex' => '#e8562a'], ['variant' => 'Peacock Velvet', 'name' => 'طاووسي', 'hex' => '#0f6b74'],
            ]],
        'كنبة جلد كلاسيك' => ['كراسي وكنب', 3400, 2990, 'SheenWoodLeatherSofa', 'leather-sofa', [273, 92, 112], 'جلد · خشب محفور',
            'كنبة جلد بإطار خشب محفور ومخدات قماش، للصالون اللي بحب الكلاسيك.', []],
        'كرسي دمشقي مطرّز' => ['كراسي وكنب', 690, 590, 'ChairDamaskPurplegold', 'damask-chair', [83, 57, 69], 'قماش دمشقي · خشب جوز',
            'نفس الكرسي بقماش دمشقي بنفسجي بنقشة ذهبية، قطعة بتلفت النظر.', []],
        'بوف حرير مدوّر' => ['إكسسوارات البيت', 320, null, 'SpecularSilkPouf', 'silk-pouf', [61, 61, 20], 'حرير',
            'بوف واطي بحرير لمّاع، للقعدة عالأرض أو لتمدّ رجليك.', []],
        'نبتة زينة بحوض فخار' => ['إكسسوارات البيت', 180, null, 'DiffuseTransmissionPlant', 'plant', [70, 66, 84], 'حوض فخار',
            'نبتة بورق ملوّن بحوض فخار، بتحيي أي زاوية.', []],
    ];

    /** Demo pieces without a model => [Pexels photo id (free stock photo, picked by hand), size in cm, material, words]. */
    private const PHOTOS = [
        'طاولة قهوة خشب' => [7607454, [90, 90, 40], 'خشب بلوط', 'طاولة قهوة مدوّرة من خشب طبيعي، بتلبق مع أي كنبة.'],
        'طاولة سفرة 6 أشخاص' => [37518005, [180, 90, 76], 'خشب صلب', 'طاولة سفرة بتساع ست أشخاص، للعزايم ولمّة العيلة.'],
    ];

    public function handle(): int
    {
        if (app()->environment('production')) {
            $this->error('This command never runs on production.');

            return self::FAILURE;
        }
        $shop = Shop::where('slug', 'demo-furniture')->first();
        if (! $shop) {
            $this->warn('No demo furniture shop here.');

            return self::SUCCESS;
        }
        $done = 0;
        foreach (self::PIECES as $name => [$section, $price, $offer, $model, $photo, $size, $material, $words, $colours]) {
            $category = Category::firstOrCreate(['shop_id' => $shop->id, 'name' => $section], ['slug' => 'demo-furniture-'.substr(md5($section), 0, 8), 'is_active' => true]);
            $product = Product::firstOrCreate(['shop_id' => $shop->id, 'name' => $name], [
                'category_id' => $category->id, 'slug' => 'demo-furniture-'.substr(md5($name), 0, 8), 'price' => $price, 'discount_price' => $offer, 'is_active' => true,
            ]);

            $photoPath = 'products/demo-furniture/'.$photo.'.jpg';
            // The photo replaces an empty one or one this command gave before, never a photo someone else put there.
            if (blank($product->main_image) || str_starts_with((string) $product->main_image, 'storage/products/demo-furniture/') || $this->option('force')) {
                Storage::disk('public')->put($photoPath, file_get_contents(resource_path('demo/furniture/'.$photo.'.jpg')));
                $product->main_image = 'storage/'.$photoPath;
            }

            $modelPath = 'products/3d/'.$shop->id.'/demo-'.$photo.'.glb';
            if ($this->option('force') || $product->model_3d !== $modelPath || ! Storage::disk('public')->exists($modelPath)) {
                try {
                    $file = Http::timeout(120)->get(sprintf(self::SOURCE, $model));
                    if ($file->successful() && substr($file->body(), 0, 4) === 'glTF') {
                        Storage::disk('public')->put($modelPath, $file->body());
                        $product->model_3d = $modelPath;
                    } else {
                        $this->warn($name.': model download failed, kept as it was.');
                    }
                } catch (\Throwable $e) {
                    $this->warn($name.': '.$e->getMessage());
                }
            }

            $product->forceFill([
                'description' => $words,
                'model_3d_size' => ['w' => $size[0], 'd' => $size[1], 'h' => $size[2]],
                'catalog_attributes' => array_merge((array) $product->catalog_attributes, array_filter([
                    'material' => $material, 'dimensions' => $size[0].' × '.$size[1].' × '.$size[2].' سم', 'model_colors' => $colours ?: null,
                    // The order form takes a colour only from this list.
                    'colors' => array_column($colours, 'name') ?: null,
                ])),
            ])->save();
            $done++;
        }
        foreach (self::PHOTOS as $name => [$id, $size, $material, $words]) {
            $product = Product::where('shop_id', $shop->id)->where('name', $name)->first();
            if (! $product) {
                continue;
            }
            $product->forceFill([
                'description' => $words,
                'catalog_attributes' => array_merge((array) $product->catalog_attributes, ['material' => $material, 'dimensions' => $size[0].' × '.$size[1].' × '.$size[2].' سم']),
            ])->save();
            if (filled($product->main_image) && ! str_starts_with((string) $product->main_image, 'storage/products/demo-furniture/') && ! $this->option('force')) {
                continue;
            }
            try {
                $response = Http::timeout(40)->get("https://images.pexels.com/photos/{$id}/pexels-photo-{$id}.jpeg", ['auto' => 'compress', 'cs' => 'tinysrgb', 'w' => 1200]);
                $bytes = $response->body();
                // Only a real JPEG is kept: an error page or anything else leaves the piece as it was.
                if ($response->successful() && str_starts_with($bytes, "\xFF\xD8\xFF") && strlen($bytes) < 3_000_000) {
                    Storage::disk('public')->put('products/demo-furniture/photo-'.$id.'.jpg', $bytes);
                    $product->update(['main_image' => 'storage/products/demo-furniture/photo-'.$id.'.jpg']);
                } else {
                    $this->warn("No photo for {$name} ({$response->status()}).");
                }
            } catch (\Throwable $e) {
                $this->warn("No photo for {$name}: the photo site could not be reached.");
            }
        }
        if (blank($shop->template)) {
            $shop->forceFill(['template' => 'showroom'])->save();
        }
        $this->info($done.' demo furniture pieces ready.');

        return self::SUCCESS;
    }
}
