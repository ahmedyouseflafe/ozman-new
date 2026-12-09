<?php

namespace App\Console\Commands;

use App\Models\{Category, Distributor, EmployeePermission, MarketListing, RealEstateProperty, Product, PromoterPost, PromoterProfile, RewardWheel, Shop, ShopCoupon, User};
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Fills a TEST copy of the site (staging) with demo shops, products and test accounts,
 * so the mobile app can be tried without touching real shops or customers.
 * Refuses to run on production.
 */
class SeedDemoData extends Command
{
    protected $signature = 'ozman:demo-data';

    protected $description = 'Create demo shops, products and test accounts on the staging copy (never on production)';

    private const SHOPS = [
        ['restaurant', 'مطعم الديمو', 'demo-restaurant', 'رام الله', [
            'سوشي' => [['سلمون رول', 45, 39], ['كاليفورنيا رول', 38, null], ['ساندويش سوشي مقلي', 42, null]],
            'برغر' => [['برغر لحمة دبل', 48, null], ['برغر دجاج كرسبي', 39, 35]],
            'مشروبات' => [['بيبسي', 8, null], ['عصير برتقال طازة', 14, null]],
        ]],
        ['cosmetics', 'إليجانس للتجميل (ديمو)', 'demo-cosmetics', 'نابلس', [
            'مكياج' => [['أحمر شفاه مات', 59, 49], ['كريم أساس خفيف', 89, null]],
            'عناية بالبشرة' => [['سيروم فيتامين C', 120, 99], ['كريم ترطيب يومي', 75, null]],
        ]],
        ['clothing', 'ستايل للملابس (ديمو)', 'demo-clothing', 'الخليل', [
            'رجالي' => [['قميص قطن أبيض', 99, null], ['جاكيت شتوي', 249, 199], ['تيشيرت قطن أساسي', 59, null]],
            'نسائي' => [['فستان صيفي', 159, 129], ['بلوزة كتان', 89, null]],
            // Trousers and shoes too, so the app's outfit builder has every piece to pick from.
            'بناطيل' => [['بنطلون جينز أزرق', 139, 119], ['بنطلون قماش أسود', 149, null], ['بنطلون شينو بيج', 129, null], ['بنطلون كارجو زيتي', 159, null]],
            'أحذية' => [['حذاء رياضي أبيض', 219, 189], ['بوط جلد بني', 289, null], ['حذاء كاجوال', 179, null]],
        ]],
        ['electronics', 'تك ستور (ديمو)', 'demo-electronics', 'جنين', [
            'سماعات' => [['سماعة بلوتوث لاسلكية', 189, 159], ['سماعة رأس للألعاب', 249, null]],
            'شواحن' => [['شاحن سريع 33 واط', 69, null], ['باور بنك 20000', 129, 109]],
        ]],
        ['furniture_appliances', 'بيت الأثاث (ديمو)', 'demo-furniture', 'طولكرم', [
            'كراسي وكنب' => [['كرسي صالون مخمل', 450, 399], ['كنبة ثلاث مقاعد', 2200, null]],
            'طاولات' => [['طاولة قهوة خشب', 380, null], ['طاولة سفرة 6 أشخاص', 1650, 1490]],
        ]],
        ['sweets', 'حلويات الديمو', 'demo-sweets', 'بيت لحم', [
            'كنافة' => [['كنافة نابلسية (كيلو)', 70, null], ['كنافة بالقشطة', 75, 65]],
            'كيك' => [['كيك شوكولاتة', 120, null], ['تشيز كيك فراولة', 110, 95]],
        ]],
    ];

    public function handle(): int
    {
        if (app()->environment('production')) {
            $this->error('This command only runs on staging/local copies, never on production.');
            return self::FAILURE;
        }

        $passwords = [];
        DB::transaction(function () use (&$passwords) {
            foreach (self::SHOPS as $index => [$type, $name, $slug, $city, $menu]) {
                $email = "demo-owner-{$type}@staging.ozman.test";
                $owner = User::where('email', $email)->first();
                if (! $owner) {
                    $passwords[$email] = Str::password(14, symbols: false);
                    $owner = User::create(['name' => 'صاحب '.$name, 'email' => $email, 'password' => Hash::make($passwords[$email]), 'role' => 'shop_owner', 'is_active' => true]);
                }
                $shop = Shop::updateOrCreate(['slug' => $slug], [
                    'user_id' => $owner->id, 'name' => $name, 'catalog_type' => $type, 'city' => $city,
                    'description' => 'متجر تجريبي لتجربة تطبيق أوزمان.', 'phone' => '0590000'.str_pad((string) $index, 3, '0', STR_PAD_LEFT),
                    'is_active' => true, 'is_accepting_orders' => true, 'loyalty_enabled' => true,
                ]);
                foreach ($menu as $categoryName => $products) {
                    $category = Category::updateOrCreate(['shop_id' => $shop->id, 'name' => $categoryName],
                        ['slug' => $slug.'-'.substr(md5($categoryName), 0, 8), 'is_active' => true]);
                    foreach ($products as $position => [$productName, $price, $discount]) {
                        Product::updateOrCreate(['shop_id' => $shop->id, 'name' => $productName], [
                            'category_id' => $category->id, 'slug' => $slug.'-'.substr(md5($productName), 0, 8),
                            'description' => 'منتج تجريبي: '.$productName.'.', 'price' => $price, 'discount_price' => $discount,
                            'is_active' => true, 'is_featured' => $position === 0,
                            // Clothes come in sizes and colours, so the app's option picker can be tried.
                            'catalog_attributes' => match (true) {
                                $type === 'clothing' && $categoryName === 'أحذية' => ['sizes' => ['40', '41', '42', '43', '44'], 'colors' => ['أسود', 'أبيض', 'بني']],
                                $type === 'clothing' => ['sizes' => ['S', 'M', 'L', 'XL'], 'colors' => ['أسود', 'أبيض', 'كحلي']],
                                // Burgers get every kind of meal choice, so the app's meal sheet can be tried.
                                $type === 'restaurant' && $categoryName === 'برغر' => [
                                    'meal_size_prices' => ['عادي:'.($discount ?: $price), 'دبل:'.(($discount ?: $price) + 12)],
                                    'addon_prices' => ['جبنة زيادة:3', 'بيض:4', 'هالبينو:2'],
                                    'removable_ingredients' => ['بصل', 'مخلل', 'صوص'],
                                    'meal_choice_groups' => [
                                        ['id' => 'drink', 'name' => 'المشروب', 'min' => 1, 'max' => 1, 'allow_repeat' => false, 'source' => 'manual',
                                            'options' => [['id' => 'cola', 'name' => 'كولا', 'price' => 0], ['id' => 'orange', 'name' => 'عصير برتقال', 'price' => 4]]],
                                        ['id' => 'sauce', 'name' => 'صوصات', 'min' => 0, 'max' => 2, 'allow_repeat' => false, 'source' => 'manual',
                                            'options' => [['id' => 'garlic', 'name' => 'ثوم', 'price' => 0], ['id' => 'bbq', 'name' => 'باربكيو', 'price' => 1], ['id' => 'spicy', 'name' => 'حار', 'price' => 1]]],
                                    ],
                                ],
                                default => null,
                            },
                        ]);
                    }
                }
            }

            // The demo restaurant gets a welcome wheel, so "sign up and spin" can be tried in the app.
            $restaurant = Shop::where('slug', 'demo-restaurant')->first();
            if ($restaurant && ! RewardWheel::where('key', 'shop_signup_'.$restaurant->id)->exists()) {
                $wheel = RewardWheel::create(['shop_id' => $restaurant->id, 'key' => 'shop_signup_'.$restaurant->id,
                    'wheel_type' => RewardWheel::TYPE_CUSTOMER_SIGNUP, 'title' => 'سجّل واربح على أول طلب', 'is_active' => true]);
                foreach ([['خصم 10%', 'percent', 10, '#08DEF4'], ['خصم 5 ₪', 'amount', 5, '#7C4DFF'], ['حظ أوفر', 'none', 0, '#27DD86'], ['خصم 15%', 'percent', 15, '#FF9F43']] as [$label, $type, $value, $color]) {
                    $wheel->segments()->create(['label' => $label, 'discount_type' => $type, 'discount_value' => $value, 'color' => $color, 'is_active' => true, 'win_quota' => 1]);
                }
            }

            // Two creators with photo posts about the demo shops, and a few free-market items, so those app screens have something in them.
            foreach ([['demo-creator-1', 'لينا تجرّب (ديمو)', 'بجرّب أكل وحلويات بلدنا وبحكيلكم رأيي 😋', ['demo-restaurant', 'demo-sweets'], '#FF6678'],
                ['demo-creator-2', 'سامي تك (ديمو)', 'مراجعات سماعات وشواحن بسعر حلو 🎧', ['demo-electronics', 'demo-clothing'], '#7C4DFF']] as $i => [$slug, $name, $bio, $shops, $color]) {
                $email = "{$slug}@staging.ozman.test";
                $user = User::where('email', $email)->first();
                if (! $user) {
                    $passwords[$email] = Str::password(14, symbols: false);
                    $user = User::create(['name' => $name, 'email' => $email, 'username' => str_replace('-', '', $slug), 'password' => Hash::make($passwords[$email]), 'role' => 'promoter', 'is_active' => true]);
                }
                $profile = PromoterProfile::where('slug', $slug)->first() ?? PromoterProfile::create(['user_id' => $user->id, 'slug' => $slug, 'display_name' => $name, 'bio' => $bio, 'is_active' => true, 'approved_at' => now()]);
                if (! DB::table('promoter_profile_slugs')->where('slug', $slug)->exists()) {
                    DB::table('promoter_profile_slugs')->insert(['slug' => $slug, 'promoter_profile_id' => $profile->id]);
                }
                if (! $profile->posts()->exists()) {
                    foreach ($shops as $n => $shopSlug) {
                        $shop = Shop::where('slug', $shopSlug)->first();
                        $profile->posts()->create(['kind' => 'post', 'type' => 'image', 'shop_id' => $shop?->id, 'is_active' => true,
                            'caption' => 'جرّبت '.($shop?->name ?? 'محل جديد').' — بنصحكم فيه 👌', 'media' => $this->demoImage('promoters/posts', $color, $n)]);
                    }
                    $profile->posts()->create(['kind' => 'story', 'type' => 'image', 'is_active' => true, 'expires_at' => now()->addDays(30),
                        'caption' => 'ستوري تجريبية ✨', 'media' => $this->demoImage('promoters/posts', $color, 9)]);
                }

                if ($i === 0 && ! MarketListing::where('user_id', $user->id)->exists()) {
                    foreach ([['جاكيت جلد شبه جديد', 120, 'clothing', 'used', 'نابلس'], ['سماعات بلوتوث بالكرتونة', 85, 'electronics', 'new', 'رام الله'], ['كرسي مكتب مريح', 150, 'home', 'used', 'الخليل']] as $k => [$title, $price, $category, $condition, $city]) {
                        $category = array_key_exists($category, config('market.categories')) ? $category : array_key_first(config('market.categories'));
                        $condition = array_key_exists($condition, config('market.conditions')) ? $condition : array_key_first(config('market.conditions'));
                        $listing = MarketListing::create(['user_id' => $user->id, 'title' => $title, 'description' => 'منتج تجريبي بالمتجر الحر.', 'price' => $price,
                            'category' => $category, 'condition' => $condition, 'city' => $city, 'quantity' => 2, 'status' => MarketListing::ACTIVE]);
                        $listing->images()->create(['path' => $this->demoImage('market/listings', ['#08DEF4', '#FFC94D', '#27DD86'][$k], $k), 'sort_order' => 0]);
                    }
                }
            }

            // A table QR for the demo restaurant, and a service company with two properties.
            if ($restaurant && ! $restaurant->restaurantTables()->exists()) {
                $restaurant->restaurantTables()->create(['name' => 'طاولة 1', 'code' => 'demotable1'.Str::lower(Str::random(22)), 'capacity' => 4, 'is_active' => true]);
            }
            $companyEmail = 'demo-owner-real_estate@staging.ozman.test';
            $companyOwner = User::where('email', $companyEmail)->first();
            if (! $companyOwner) {
                $passwords[$companyEmail] = Str::password(14, symbols: false);
                $companyOwner = User::create(['name' => 'صاحب شركة الديمو', 'email' => $companyEmail, 'password' => Hash::make($passwords[$companyEmail]), 'role' => 'shop_owner', 'is_active' => true]);
            }
            $company = Shop::updateOrCreate(['slug' => 'demo-company'], ['user_id' => $companyOwner->id, 'name' => 'شركة البيت (ديمو)', 'catalog_type' => 'real_estate',
                'city' => 'رام الله', 'description' => 'شركة تجريبية: خدمات وعقارات.', 'phone' => '0590000900', 'whatsapp' => '0590000900', 'is_active' => true, 'is_accepting_orders' => true]);
            foreach ([['شقة 3 غرف بالماصيون', 'rent', 2800, 3, 140, 'flat'], ['بيت مستقل مع حديقة', 'sale', 950000, 5, 260, 'house']] as $k => [$title, $purpose, $price, $rooms, $area, $slug]) {
                RealEstateProperty::firstOrCreate(['shop_id' => $company->id, 'slug' => 'demo-'.$slug], ['purpose' => $purpose, 'property_type' => $k ? 'house' : 'apartment',
                    'title' => $title, 'description' => 'عقار تجريبي لتجربة التطبيق.', 'price' => $price, 'currency' => 'ILS', 'city' => 'رام الله', 'neighborhood' => 'الماصيون',
                    'latitude' => 31.9038 + $k * 0.004, 'longitude' => 35.1958 + $k * 0.004,
                    'rooms' => $rooms, 'bathrooms' => 2, 'area' => $area, 'has_balcony' => true, 'has_elevator' => ! $k, 'status' => 'published', 'published_at' => now()]);
            }

            // A Krembo-style company with a point of sale, and one of its distributors (who manages marketers in the app).
            $kremboEmail = 'demo-owner-krembo@staging.ozman.test';
            $kremboOwner = User::where('email', $kremboEmail)->first();
            if (! $kremboOwner) {
                $passwords[$kremboEmail] = Str::password(14, symbols: false);
                $kremboOwner = User::create(['name' => 'صاحب شركة كريمبو الديمو', 'email' => $kremboEmail, 'password' => Hash::make($passwords[$kremboEmail]), 'role' => 'shop_owner', 'is_active' => true]);
            }
            $krembo = Shop::updateOrCreate(['slug' => 'demo-krembo'], ['user_id' => $kremboOwner->id, 'name' => 'كريمبو (ديمو)', 'catalog_type' => 'krembo',
                'city' => 'نابلس', 'description' => 'شركة توزيع تجريبية.', 'phone' => '0590000950', 'whatsapp' => '0590000950', 'is_active' => true, 'is_accepting_orders' => true]);
            $krembo->outlets()->firstOrCreate(['name' => 'سوبرماركت الديمو'], ['region' => 'نابلس', 'address' => 'شارع فيصل (تجربة)', 'phone' => '0590000951', 'is_active' => true]);
            // Its products, so the customer network page and the distributor's orders have something to pick.
            foreach (['شوكولاتة' => [['كريمبو كلاسيك (كرتونة 24)', 96, null], ['كريمبو بالفانيلا (كرتونة 24)', 96, 89]], 'بسكويت' => [['بسكويت بالشوكولاتة (كرتونة)', 60, null]]] as $categoryName => $items) {
                $category = Category::updateOrCreate(['shop_id' => $krembo->id, 'name' => $categoryName], ['slug' => 'demo-krembo-'.substr(md5($categoryName), 0, 8), 'is_active' => true]);
                foreach ($items as $position => [$productName, $price, $discount]) {
                    Product::updateOrCreate(['shop_id' => $krembo->id, 'name' => $productName], ['category_id' => $category->id, 'slug' => 'demo-krembo-'.substr(md5($productName), 0, 8),
                        'description' => 'منتج تجريبي: '.$productName.'.', 'price' => $price, 'discount_price' => $discount, 'is_active' => true, 'is_featured' => $position === 0]);
                }
            }
            $distributorEmail = 'demo-distributor@staging.ozman.test';
            $distributorUser = User::where('email', $distributorEmail)->first();
            if (! $distributorUser) {
                $passwords[$distributorEmail] = Str::password(14, symbols: false);
                $distributorUser = User::create(['name' => 'موزع الديمو', 'email' => $distributorEmail, 'password' => Hash::make($passwords[$distributorEmail]), 'role' => 'distributor', 'is_active' => true]);
            }
            EmployeePermission::firstOrCreate(['user_id' => $distributorUser->id, 'permission' => 'distributors.marketers']);
            Distributor::firstOrCreate(['user_id' => $distributorUser->id, 'shop_id' => $krembo->id], ['name' => 'موزع الديمو', 'email' => $distributorEmail, 'phone' => '0590000960', 'is_active' => true]);

            $customerEmail = 'demo-customer@staging.ozman.test';
            if (! User::where('email', $customerEmail)->exists()) {
                $passwords[$customerEmail] = Str::password(14, symbols: false);
                User::create(['name' => 'زبون تجريبي', 'email' => $customerEmail, 'username' => 'democustomer', 'password' => Hash::make($passwords[$customerEmail]), 'role' => 'customer', 'is_active' => true]);
            }
            // A (fake) phone, so the assistant can book a salon appointment for the demo customer.
            User::where('email', $customerEmail)->where(fn ($q) => $q->whereNull('phone')->orWhere('phone', ''))->update(['phone' => '0599000111']);

            // A discount code at the demo restaurant, to try coupons on the website and in the app.
            if ($restaurant) {
                ShopCoupon::firstOrCreate(['shop_id' => $restaurant->id, 'code' => 'DEMO10'], ['type' => 'percent', 'value' => 10, 'min_total' => 30, 'per_customer' => 5, 'is_active' => true]);
            }
        });

        $this->demoChair();
        $this->info('Demo shops: '.Shop::where('slug', 'like', 'demo-%')->count().' · demo products: '.Product::whereIn('shop_id', Shop::where('slug', 'like', 'demo-%')->pluck('id'))->count());
        if ($passwords) {
            $this->warn('New test accounts (shown once — keep them for testing the app on staging):');
            foreach ($passwords as $email => $password) {
                $this->line("  {$email}  {$password}");
            }
        } else {
            $this->line('Test accounts already exist; passwords unchanged.');
        }

        return self::SUCCESS;
    }

    /** A plain coloured picture for demo posts and listings (the GD extension draws it). */
    /** One demo furniture piece gets a real 3D model (a free sample chair), so "see it in your room" can be tried. */
    private function demoChair(): void
    {
        $product = Product::whereHas('shop', fn ($q) => $q->where('slug', 'demo-furniture'))->where('name', 'كرسي صالون مخمل')->first();
        if (! $product || ($product->model_3d && Storage::disk('public')->exists($product->model_3d))) {
            return;
        }
        try {
            // Khronos glTF sample "SheenChair" (CC BY 4.0, Wayfair).
            $file = Http::timeout(60)->get('https://raw.githubusercontent.com/KhronosGroup/glTF-Sample-Assets/main/Models/SheenChair/glTF-Binary/SheenChair.glb');
            if (! $file->successful() || substr($file->body(), 0, 4) !== 'glTF') {
                $this->warn('Demo chair model: download failed, skipped.');

                return;
            }
            $path = 'products/3d/'.$product->shop_id.'/demo-chair.glb';
            Storage::disk('public')->put($path, $file->body());
            $product->forceFill(['model_3d' => $path, 'model_3d_size' => ['w' => 70, 'd' => 75, 'h' => 85]])->save();
        } catch (\Throwable $e) {
            $this->warn('Demo chair model: '.$e->getMessage());
        }
    }

    private function demoImage(string $dir, string $hex, int $n): string
    {
        $path = $dir.'/demo-'.substr(md5($hex.$n.$dir), 0, 10).'.png';
        if (! Storage::disk('local')->exists($path)) {
            [$r, $g, $b] = sscanf($hex, '#%02x%02x%02x');
            $image = imagecreatetruecolor(720, 960);
            imagefill($image, 0, 0, imagecolorallocate($image, $r, $g, $b));
            $light = imagecolorallocatealpha($image, 255, 255, 255, 80);
            imagefilledellipse($image, 200 + 60 * $n, 320, 420, 420, $light);
            imagefilledellipse($image, 560, 760 - 40 * $n, 300, 300, $light);
            ob_start();
            imagepng($image);
            Storage::disk('local')->put($path, (string) ob_get_clean());
            imagedestroy($image);
        }

        return $path;
    }
}
