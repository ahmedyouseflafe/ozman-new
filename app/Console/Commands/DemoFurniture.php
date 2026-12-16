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
 * Wayfair / Darmstadt Graphics Group / Polyhaven; https://github.com/KhronosGroup/glTF-Sample-Assets), a photo of each made from its own model, real sizes and colours,
 * and wears the "showroom" look. A real shop uses models of its own pieces.
 */
class DemoFurniture extends Command
{
    protected $signature = 'ozman:demo-furniture {--force : fetch the models and replace the photos again}';

    protected $description = 'Give the demo furniture shop 3D pieces and the showroom look (never on production)';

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

    /**
     * Demo rooms for the "home" look: a free stock photo of a room (Pexels, picked by hand) and the pieces in it, each
     * marked where it stands. [room name, photo id, part of the photo kept as [top, bottom] in %, pieces].
     * A piece: [name, section, price, offer price, x %, y %, half-width of its own picture in %, words].
     */
    private const ROOMS = [
        ['الصالون', 15269328, [28, 72], [
            ['كنبة بيج ثلاث مقاعد', 'كراسي وكنب', 2600, null, 22, 45, 24, 'كنبة قماش بيج بمخدات واسعة وأرجل معدن رفيعة.'],
            ['طاولة قهوة خشب غامق', 'طاولات', 540, null, 38, 84, 26, 'طاولة قهوة واطية بسطح خشب مخطط.'],
            ['بوفيه خشب جوز', 'خزائن وبوفيهات', 1900, 1690, 83, 58, 18, 'بوفيه بخشب جوز لمّاع، للصالون أو السفرة.'],
            ['سكملة مدوّرة', 'كراسي وكنب', 190, null, 67, 78, 11, 'سكملة مدوّرة بتنحط وين ما بدك.'],
        ]],
        ['غرفة النوم', 7147299, [0, 100], [
            ['سرير مزدوج مبطّن', 'غرف النوم', 2400, 2150, 62, 70, 26, 'سرير مزدوج بظهر مبطّن أبيض.'],
            ['ستائر مخمل', 'إكسسوارات البيت', 420, null, 13, 42, 12, 'ستائر مخمل تقيلة بتعتّم الغرفة.'],
            ['بنش آخر السرير', 'غرف النوم', 480, null, 93, 86, 9, 'بنش مبطّن بينحط آخر السرير.'],
            ['ثريا سقف', 'إكسسوارات البيت', 650, null, 41, 11, 12, 'ثريا سقف بأذرع معدن وإضاءة دافية.'],
        ]],
        ['السفرة', 37518005, [0, 100], [
            ['طاولة سفرة 6 أشخاص', 'طاولات', 1650, 1490, 47, 52, 0, ''],
            ['كرسي سفرة خشب', 'كراسي وكنب', 290, null, 24, 62, 13, 'كرسي سفرة بإطار خشب وظهر مقشّش.'],
            ['سجادة جوت', 'إكسسوارات البيت', 380, null, 82, 86, 16, 'سجادة جوت طبيعي بتدفّي الأرضية.'],
        ]],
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

            // The sample model, made light for phones (textures at 1024 px in WebP, fewer triangles), kept in resources/demo/furniture.
            $modelPath = 'products/3d/'.$shop->id.'/demo-'.$photo.'-lite.glb';
            if ($this->option('force') || $product->model_3d !== $modelPath || ! Storage::disk('public')->exists($modelPath)) {
                Storage::disk('public')->put($modelPath, file_get_contents(resource_path('demo/furniture/'.$photo.'.glb')));
                $product->model_3d = $modelPath;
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
        // Rooms are for the "home" look; nothing is fetched for it until that look is offered.
        $rooms = config('shop_templates.furniture_appliances.home') ? $this->rooms($shop) : [];
        if ($rooms) {
            $shop->forceFill(['template_options' => array_merge((array) $shop->template_options, ['rooms' => $rooms])])->save();
        }
        // The velvet sofa's "story" opens the showroom look: 120 pictures of it drawn ahead from its own model
        // (public/templates/showroom/story/demo-sofa), with the page's colour and headline for each chapter.
        $hero = Product::where('shop_id', $shop->id)->where('name', 'كنبة ثلاث مقاعد')->first();
        if ($hero) {
            $shop->forceFill(['template_options' => array_merge((array) $shop->template_options, ['story' => [
                'base' => 'templates/showroom/story/demo-sofa/f-', 'count' => 120, 'product' => $hero->id,
                'chapters' => [
                    ['from' => 0, 'bg' => '#ece6dc', 'ink' => '#1d1a16', 'accent' => '#a8502c', 'kicker' => ['ar' => 'كنبة ثلاث مقاعد · مخمل', 'he' => 'ספה תלת־מושבית · קטיפה', 'en' => 'Three-seat sofa · velvet'],
                        'title' => ['ar' => 'صُنعت|لتحضنك.', 'he' => 'נוצרה|לחבק.', 'en' => 'Made|to hold you.'], 'text' => ['ar' => 'انزل وشوفها بتتفكك، بتتلوّن، وبترجع قدامك.', 'he' => 'גללו וראו אותה מתפרקת, מחליפה צבעים וחוזרת.', 'en' => 'Scroll and watch it come apart, change colour and settle again.']],
                    ['from' => 0.21, 'bg' => '#14213f', 'ink' => '#f5efe4', 'accent' => '#e9b872', 'kicker' => ['ar' => 'من جوّا', 'he' => 'מבפנים', 'en' => 'Inside'],
                        'title' => ['ar' => 'مبنية|لتعيش.', 'he' => 'בנויה|להישאר.', 'en' => 'Built|to last.'], 'text' => ['ar' => 'جسم واحد منحني على أرجل معدن رفيعة. كل قطعة بمكانها.', 'he' => 'גוף מעוגל אחד על רגלי מתכת דקות. כל חלק במקומו.', 'en' => 'One curved body on slim metal legs. Every part in its place.']],
                    ['from' => 0.462, 'bg' => '#3a2e22', 'ink' => '#f3e9d8', 'accent' => '#d9c29a', 'kicker' => ['ar' => 'خمس ألوان · مزاجك بيختار', 'he' => 'חמישה צבעים', 'en' => 'Five colours · your mood picks'], 'title' => ['ar' => 'شامبين.', 'he' => 'שמפניה.', 'en' => 'Champagne.']],
                    ['from' => 0.546, 'bg' => '#6e2f3c', 'ink' => '#fbeef0', 'accent' => '#f2c4c9', 'kicker' => ['ar' => 'خمس ألوان · مزاجك بيختار', 'he' => 'חמישה צבעים', 'en' => 'Five colours · your mood picks'], 'title' => ['ar' => 'وردي|فاتح.', 'he' => 'ורוד|בהיר.', 'en' => 'Pale|pink.']],
                    ['from' => 0.63, 'bg' => '#23282b', 'ink' => '#eef1f2', 'accent' => '#aab4b9', 'kicker' => ['ar' => 'خمس ألوان · مزاجك بيختار', 'he' => 'חמישה צבעים', 'en' => 'Five colours · your mood picks'], 'title' => ['ar' => 'رمادي.', 'he' => 'אפור.', 'en' => 'Grey.']],
                    ['from' => 0.714, 'bg' => '#d7a534', 'ink' => '#1a1712', 'accent' => '#1a1712', 'kicker' => ['ar' => 'خمس ألوان · مزاجك بيختار', 'he' => 'חמישה צבעים', 'en' => 'Five colours · your mood picks'], 'title' => ['ar' => 'أسود.', 'he' => 'שחור.', 'en' => 'Black.']],
                    ['from' => 0.798, 'bg' => '#ece6dc', 'ink' => '#1d1a16', 'accent' => '#a8502c', 'kicker' => ['ar' => '219 × 102 × 79 سم', 'he' => '219 × 102 × 79 ס״מ', 'en' => '219 × 102 × 79 cm'],
                        'title' => ['ar' => 'ببيتك،|بحجمها.', 'he' => 'אצלכם,|בגודל אמיתי.', 'en' => 'At home,|at real size.'], 'text' => ['ar' => 'حطها بغرفتك من كاميرا تلفونك قبل ما تشتري.', 'he' => 'הציבו אותה בחדר דרך המצלמה לפני הקנייה.', 'en' => 'Place it in your room through the camera before you buy.'], 'act' => 'room'],
                ],
            ]])])->save();
        }

        // The opening film: a room that furnishes itself (a short video cut into pictures, wide and tall), played by the
        // scroll over the whole first screen. Only the page's opening; the pieces are sold from the catalogue below.
        $wall = ['bg' => '#e6dfd3', 'ink' => '#1d1a16', 'accent' => '#a8502c'];
        $shop->forceFill(['template_options' => array_merge((array) $shop->template_options, ['film' => [
            'base' => 'templates/showroom/story/demo-room/f-', 'count' => 192, 'width' => 1280, 'height' => 720,
            'base_tall' => 'templates/showroom/story/demo-room-tall/f-', 'count_tall' => 192,
            'chapters' => [
                $wall + ['from' => 0, 'kicker' => ['ar' => $shop->name, 'he' => $shop->name, 'en' => $shop->name],
                    'title' => ['ar' => 'كل بيت|بيبدأ فاضي.', 'he' => 'כל בית|מתחיל ריק.', 'en' => 'Every home|starts empty.'],
                    'text' => ['ar' => 'انزل وشوف كيف بيتعبّى.', 'he' => 'גללו וראו איך הוא מתמלא.', 'en' => 'Scroll and watch it fill.']],
                $wall + ['from' => 0.2, 'title' => ['ar' => 'قطعة|ورا قطعة.', 'he' => 'פריט|אחרי פריט.', 'en' => 'Piece|by piece.']],
                $wall + ['from' => 0.55, 'title' => ['ar' => 'لحد ما|يصير إلك.', 'he' => 'עד שהוא|נהיה שלכם.', 'en' => 'Until it|becomes yours.']],
                $wall + ['from' => 0.86, 'title' => ['ar' => 'هلقيت|صار بيت.', 'he' => 'עכשיו|זה בית.', 'en' => 'Now|it is home.'], 'act' => 'browse'],
            ],
        ]])])->save();

        if (blank($shop->template)) {
            $shop->forceFill(['template' => 'showroom'])->save();
        }
        $this->info($done.' demo furniture pieces ready, '.count($rooms).' rooms.');

        return self::SUCCESS;
    }

    /** Fetches the room photos, makes each piece's own picture from its corner of the photo, and returns the rooms to save. */
    private function rooms(Shop $shop): array
    {
        $rooms = [];
        foreach (self::ROOMS as [$name, $id, $band, $pieces]) {
            $path = 'shops/'.$shop->id.'/rooms/demo-'.$id.'.jpg';
            $disk = Storage::disk('public');
            if ($this->option('force') || ! $disk->exists($path)) {
                try {
                    $response = Http::timeout(60)->get("https://images.pexels.com/photos/{$id}/pexels-photo-{$id}.jpeg", ['auto' => 'compress', 'cs' => 'tinysrgb', 'w' => 1600]);
                    $photo = $response->successful() && str_starts_with($response->body(), "\xFF\xD8\xFF") ? @imagecreatefromstring($response->body()) : false;
                } catch (\Throwable $e) {
                    $photo = false;
                }
                if (! $photo) {
                    $this->warn("No photo for the room {$name}.");

                    continue;
                }
                $top = (int) round(imagesy($photo) * $band[0] / 100);
                $kept = imagecrop($photo, ['x' => 0, 'y' => $top, 'width' => imagesx($photo), 'height' => (int) round(imagesy($photo) * ($band[1] - $band[0]) / 100)]);
                ob_start();
                imagejpeg($kept, null, 84);
                $disk->put($path, (string) ob_get_clean());
            }
            $room = @imagecreatefromstring((string) $disk->get($path));
            $spots = [];
            foreach ($pieces as [$piece, $section, $price, $offer, $x, $y, $half, $words]) {
                $category = Category::firstOrCreate(['shop_id' => $shop->id, 'name' => $section], ['slug' => 'demo-furniture-'.substr(md5($section), 0, 8), 'is_active' => true]);
                $product = Product::firstOrCreate(['shop_id' => $shop->id, 'name' => $piece], [
                    'category_id' => $category->id, 'slug' => 'demo-furniture-'.substr(md5($piece), 0, 8), 'price' => $price, 'discount_price' => $offer, 'is_active' => true, 'description' => $words,
                ]);
                // The piece's own picture: its corner of the room photo (only where the piece has none of its own).
                if ($half > 0 && $room && (blank($product->main_image) || $this->option('force'))) {
                    $side = (int) round(imagesx($room) * $half * 2 / 100);
                    $left = (int) max(0, min(imagesx($room) - $side, round(imagesx($room) * $x / 100 - $side / 2)));
                    $up = (int) max(0, min(max(0, imagesy($room) - $side), round(imagesy($room) * $y / 100 - $side / 2)));
                    $cut = imagecrop($room, ['x' => $left, 'y' => $up, 'width' => $side, 'height' => min($side, imagesy($room))]);
                    if ($cut) {
                        $square = imagescale($cut, 700, 700);
                        ob_start();
                        imagejpeg($square, null, 86);
                        $own = 'products/demo-furniture/room-'.substr(md5($piece), 0, 10).'.jpg';
                        $disk->put($own, (string) ob_get_clean());
                        $product->update(['main_image' => 'storage/'.$own]);
                    }
                }
                $spots[] = ['product' => $product->id, 'x' => $x, 'y' => $y];
            }
            $rooms[] = ['name' => $name, 'image' => 'storage/'.$path, 'spots' => $spots];
        }

        return $rooms;
    }
}
