<?php

namespace App\Console\Commands;

use App\Models\Agent;
use App\Models\Category;
use App\Models\Distributor;
use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Staging/local only: gives the Ozman drinks page something to show. Two sections of drinks with pack, carton and
 * pallet prices for shops, drawn demo cans (not photos of real products), and a few demo distributors. It only ever
 * fills an Ozman shop that has no drinks of its own, or one this command filled before; real drinks are never touched.
 */
class DemoDrinks extends Command
{
    protected $signature = 'ozman:demo-drinks';

    protected $description = 'Demo drinks, prices and distributors for the Ozman drinks page (never on production)';

    private const MARK = 'demo-drinks-';

    /** Section => [Hebrew, English, [drink => [picture, Hebrew, English, words, pack, carton, pallet]]]. */
    private const DRINKS = [
        'كولا اوزمان' => ['קולה Ozman', 'Ozman Cola', [
            'كولا أوزمان كلاسيك 330 مل' => ['cola-classic', 'קולה Ozman קלאסי 330 מ"ל', 'Ozman Cola Classic 330 ml', 'الطعم الأصلي. الكرتونة 24 علبة.', 2.4, 52, 4680],
            'كولا أوزمان زيرو 330 مل' => ['cola-zero', 'קולה Ozman זירו 330 מ"ל', 'Ozman Cola Zero 330 ml', 'نفس الطعم بدون سكر. الكرتونة 24 علبة.', 2.5, 54, 4860],
            'كولا أوزمان ليمون 330 مل' => ['cola-lemon', 'קולה Ozman לימון 330 מ"ל', 'Ozman Cola Lemon 330 ml', 'كولا بلمسة ليمون. الكرتونة 24 علبة.', 2.6, 56, 5040],
        ]],
        'مشروبات الطاقة' => ['משקאות אנרגיה', 'Energy drinks', [
            'أوزمان إنرجي 250 مل' => ['energy-classic', 'Ozman אנרג\'י 250 מ"ל', 'Ozman Energy 250 ml', 'مشروب طاقة كلاسيك. الكرتونة 24 علبة.', 3.6, 78, 7020],
            'أوزمان إنرجي توت 250 مل' => ['energy-berry', 'Ozman אנרג\'י פירות יער 250 מ"ל', 'Ozman Energy Berry 250 ml', 'طاقة بطعم التوت. الكرتونة 24 علبة.', 3.8, 82, 7380],
            'أوزمان إنرجي زيرو 250 مل' => ['energy-zero', 'Ozman אנרג\'י זירו 250 מ"ל', 'Ozman Energy Zero 250 ml', 'طاقة بدون سكر. الكرتونة 24 علبة.', 3.8, 82, 7380],
        ]],
    ];

    /** Demo people: name, address, phone (not a real number), place. */
    private const PEOPLE = [
        ['موزّع تجريبي · رام الله', 'رام الله، شارع الإرسال', '0500000001', 31.9038, 35.2034],
        ['موزّع تجريبي · نابلس', 'نابلس، شارع رفيديا', '0500000002', 32.2211, 35.2544],
        ['موزّع تجريبي · الخليل', 'الخليل، عين سارة', '0500000003', 31.5326, 35.0998],
        ['موزّع تجريبي · أريحا', 'أريحا، شارع القدس', '0500000004', 31.8611, 35.4618],
    ];

    public function handle(): int
    {
        if (app()->environment('production')) {
            $this->error('This command never runs on production.');

            return self::FAILURE;
        }

        $owner = User::query()->where('role', 'super_admin')->orderBy('id')->first() ?: User::query()->orderBy('id')->first();
        if (! $owner) {
            $this->warn('No account to own the Ozman shop here.');

            return self::SUCCESS;
        }
        $shop = Shop::firstOrCreate(['slug' => 'ozman'], [
            'user_id' => $owner->id, 'name' => 'Ozman', 'description' => 'المتجر الأساسي لقسم Ozman العلوي.', 'is_active' => true,
        ]);

        // Real drinks are never mixed with demo ones.
        $real = $shop->products()->where('slug', 'not like', self::MARK.'%')->exists();
        if ($real) {
            $this->warn('The Ozman shop here has drinks of its own; nothing was changed.');

            return self::SUCCESS;
        }

        $made = 0;
        foreach (self::DRINKS as $section => [$sectionHe, $sectionEn, $drinks]) {
            $category = Category::firstOrCreate(['shop_id' => $shop->id, 'name' => $section], [
                'slug' => self::MARK.substr(md5($section), 0, 8), 'name_translations' => ['he' => $sectionHe, 'en' => $sectionEn], 'is_active' => true,
            ]);
            foreach ($drinks as $name => [$picture, $he, $en, $words, $pack, $carton, $pallet]) {
                $path = 'products/demo-drinks/'.$picture.'.png';
                Storage::disk('public')->put($path, file_get_contents(resource_path('demo/drinks/'.$picture.'.png')));
                Product::updateOrCreate(['shop_id' => $shop->id, 'slug' => self::MARK.$picture], [
                    'category_id' => $category->id, 'name' => $name, 'name_translations' => ['he' => $he, 'en' => $en], 'description' => $words,
                    'main_image' => 'storage/'.$path, 'price' => $pack, 'is_active' => true,
                    'package_price' => $pack, 'carton_price' => $carton, 'pallet_price' => $pallet,
                    'show_package_price' => true, 'show_carton_price' => true, 'show_pallet_price' => true,
                ]);
                $made++;
            }
        }

        foreach (self::PEOPLE as [$name, $address, $phone, $lat, $lng]) {
            Distributor::firstOrCreate(['shop_id' => $shop->id, 'name' => $name], [
                'address' => $address, 'phone' => $phone, 'whatsapp' => $phone, 'latitude' => $lat, 'longitude' => $lng, 'is_active' => true,
            ]);
        }
        Agent::firstOrCreate(['shop_id' => $shop->id, 'name' => 'وكيل تجريبي · الشمال'], [
            'address' => 'جنين، شارع حيفا', 'phone' => '0500000005', 'whatsapp' => '0500000005', 'latitude' => 32.4607, 'longitude' => 35.2958, 'is_active' => true,
        ]);

        $this->info("Ozman drinks demo: {$made} drinks, ".count(self::PEOPLE).' distributors, 1 agent. Page: '.route('ozman.drinks'));

        return self::SUCCESS;
    }
}
