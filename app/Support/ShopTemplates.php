<?php

namespace App\Support;

use App\Models\Product;
use App\Models\Shop;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/** Which look a shop's public page wears (config/shop_templates.php), and what the looks need from the shop's products. */
class ShopTemplates
{
    /** @return array<string, array<string, mixed>> the looks this kind of shop can pick, the default first */
    public static function for(Shop $shop): array
    {
        return (array) config('shop_templates.'.$shop->catalog_type, []);
    }

    public static function default(Shop $shop): ?string
    {
        return array_key_first(self::for($shop));
    }

    /**
     * The look to draw now: the one the shop picked, or the default. `?template=` shows another one for this visit
     * only (the owner's preview before picking; it changes nothing that is saved).
     */
    public static function active(Shop $shop, ?Request $request = null): ?string
    {
        $all = self::for($shop);
        $asked = $request?->query('template');
        if (is_string($asked) && isset($all[$asked])) {
            return $asked;
        }

        return isset($all[(string) $shop->template]) ? $shop->template : self::default($shop);
    }

    /**
     * The meals that get a screen of their own in a showcase look: the ones the shop picked, else its offers first,
     * then meals that can be shown well (taken apart in 3D, or with a photo), spread over the menu's sections.
     *
     * @param  Collection<int, Product>  $products
     * @return Collection<int, Product>
     */
    public static function showcase(Shop $shop, Collection $products, int $count = 4): Collection
    {
        $picked = collect((array) data_get($shop->template_options, 'featured', []))->map(fn ($id) => (int) $id);
        if ($picked->isNotEmpty()) {
            $chosen = $picked->map(fn ($id) => $products->firstWhere('id', $id))->filter()->values();
            if ($chosen->isNotEmpty()) {
                return $chosen->take($count);
            }
        }

        $showable = $products->filter(fn (Product $p) => self::hasParts($p) || filled($p->main_image));
        // A meal's own photo is the real thing, so those lead; then stacked meals (burger, sandwich), which are put together best in 3D.
        $stacked = fn (Product $p) => self::hasParts($p) && in_array(($p->catalog_attributes ?? [])['meal_shape'] ?? '', ['burger', 'sandwich'], true);
        $ranked = $showable->sortByDesc(fn (Product $p) => (filled($p->main_image) ? 8 : 0) + ($stacked($p) ? 4 : 0) + (self::hasParts($p) ? 2 : 0) + ($p->discount_price ? 1 : 0))->values();

        // One per section first, so the showcase isn't four burgers; then whatever is left.
        $first = $ranked->unique('category_id');
        $rest = $ranked->reject(fn (Product $p) => $first->contains('id', $p->id));

        return $first->concat($rest)->take($count)->values();
    }

    public static function hasParts(Product $product): bool
    {
        $attributes = $product->catalog_attributes ?? [];

        return ($attributes['meal_parts_status'] ?? null) === 'confirmed' && ! empty($attributes['meal_parts']);
    }

    /** The big two-line headline over a meal: the shop's own words, else a phrase that fits the kind of meal. */
    private const PHRASES = [
        ['/كرسبي|مقرمش|مقلي|crispy|crunch|fried|קריספי|פריך/iu', ['ar' => ['مقرمش', 'من أول عضّة.'], 'he' => ['פריך', 'מהביס הראשון.'], 'en' => ['Made', 'to crunch.']]],
        ['/برغر|برجر|burger|המבורגר|בורגר/iu', ['ar' => ['معمول', 'ليشبّعك.'], 'he' => ['בנוי', 'לביס גדול.'], 'en' => ['Built', 'to bite.']]],
        ['/سوشي|رول|ماكي|sushi|roll|maki|סושי|רול/iu', ['ar' => ['ملفوف', 'بإتقان.'], 'he' => ['מגולגל', 'בדיוק.'], 'en' => ['Rolled', 'to perfection.']]],
        ['/بيتزا|pizza|פיצה/iu', ['ar' => ['من الفرن', 'لإيدك.'], 'he' => ['מהתנור', 'אליך.'], 'en' => ['Fired', 'to melt.']]],
        ['/شاورما|ساندويش|سندويش|صاج|راب|wrap|sandwich|shawarma|שווארמה|כריך|טורטייה/iu', ['ar' => ['ملفوف', 'على أصوله.'], 'he' => ['עטוף', 'כמו שצריך.'], 'en' => ['Wrapped', 'just right.']]],
        ['/عصير|مشروب|بيبسي|كولا|قهوة|شاي|ليمون|juice|cola|pepsi|coffee|tea|drink|מיץ|קולה|קפה|משקה/iu', ['ar' => ['بارد', 'ومنعش.'], 'he' => ['קר', 'ומרענן.'], 'en' => ['Poured', 'to refresh.']]],
        ['/حلو|كيك|كنافة|وافل|كريب|بوظة|شوكولا|cake|waffle|crepe|dessert|ice ?cream|chocolate|עוגה|וופל|קינוח|גלידה/iu', ['ar' => ['حلو', 'زي ما بتحب.'], 'he' => ['מתוק', 'כמו שאוהבים.'], 'en' => ['Made', 'to indulge.']]],
        ['/سلطة|salad|סלט/iu', ['ar' => ['طازة', 'من الأرض.'], 'he' => ['טרי', 'מהשדה.'], 'en' => ['Fresh', 'off the field.']]],
    ];

    private const SPARE = [
        ['ar' => ['طازة', 'كل يوم.'], 'he' => ['טרי', 'כל יום.'], 'en' => ['Fresh', 'every day.']],
        ['ar' => ['طعم', 'ما بينتسى.'], 'he' => ['טעם', 'שלא שוכחים.'], 'en' => ['A taste', 'to remember.']],
        ['ar' => ['محضّر', 'على أصوله.'], 'he' => ['מוכן', 'כמו שצריך.'], 'en' => ['Made', 'the right way.']],
        ['ar' => ['جرّبه', 'مرة وحدة.'], 'he' => ['נסו', 'פעם אחת.'], 'en' => ['Try it', 'just once.']],
    ];

    /**
     * Headlines for a showcase, one per meal and no two alike.
     *
     * @param  Collection<int, Product>  $products
     * @return array<int, array{0: string, 1: string}> by product id
     */
    public static function headlines(Shop $shop, Collection $products, string $locale): array
    {
        $locale = in_array($locale, ['ar', 'he', 'en'], true) ? $locale : 'ar';
        $own = (array) data_get($shop->template_options, 'headlines', []);
        $used = [];
        $spare = 0;
        $out = [];
        foreach ($products as $product) {
            $mine = $own[$product->id][$locale] ?? null;
            if (is_array($mine) && filled($mine[0] ?? null)) {
                $out[$product->id] = [(string) $mine[0], (string) ($mine[1] ?? '')];

                continue;
            }
            $text = $product->name.' '.($product->category?->name ?? '');
            $phrase = null;
            foreach (self::PHRASES as [$pattern, $lines]) {
                if (preg_match($pattern, $text) && ! in_array($lines[$locale][0].$lines[$locale][1], $used, true)) {
                    $phrase = $lines[$locale];
                    break;
                }
            }
            while (! $phrase && $spare < count(self::SPARE)) {
                $candidate = self::SPARE[$spare++][$locale];
                if (! in_array($candidate[0].$candidate[1], $used, true)) {
                    $phrase = $candidate;
                }
            }
            $phrase ??= [$product->localized('name'), ''];
            $used[] = $phrase[0].$phrase[1];
            $out[$product->id] = $phrase;
        }

        return $out;
    }
}
