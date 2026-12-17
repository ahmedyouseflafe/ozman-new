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

    /**
     * The pieces that get a screen of their own in a furniture showcase: the ones the shop picked, else the ones with a
     * 3D model (offers first). Only pieces with a model are taken: the screen is the model itself.
     *
     * @param  Collection<int, Product>  $products
     * @return Collection<int, Product>
     */
    public static function pieces(Shop $shop, Collection $products, int $count = 3): Collection
    {
        $with = $products->filter(fn (Product $p) => filled($p->model_3d))->values();
        $picked = collect((array) data_get($shop->template_options, 'featured', []))->map(fn ($id) => (int) $id);
        $chosen = $picked->map(fn ($id) => $with->firstWhere('id', $id))->filter()->values();
        if ($chosen->isNotEmpty()) {
            return $chosen->take($count);
        }

        // A piece whose colours can be tried shows the most, so it opens the page.
        return $with->sortByDesc(fn (Product $p) => 4 * count((array) ($p->catalog_attributes['model_colors'] ?? [])) + ($p->is_featured ? 2 : 0) + ($p->discount_price ? 1 : 0))->take($count)->values();
    }

    /**
     * The opening films a look of this shop can wear (config/shop_films.php), the look's own first.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function films(Shop $shop, ?string $template = null): array
    {
        $template ??= self::active($shop);

        return array_filter((array) config('shop_films', []), fn ($film) => ($film['catalog'] ?? null) === $shop->catalog_type
            && in_array($template, (array) ($film['templates'] ?? []), true) && is_file(public_path(($film['base'] ?? '').'000.webp')));
    }

    /**
     * The film that opens the shop's page in this look, ready to draw, or null: the one the shop picked, else the
     * look's own; none when the shop turned it off or the look has no film. The shop's own headlines lie over the
     * film's (each of the film's moments keeps its place; only the words change).
     *
     * @return array<string, mixed>|null
     */
    public static function film(Shop $shop, ?string $template = null): ?array
    {
        $template ??= self::active($shop);
        if (! in_array('film', self::options($shop, $template), true)) {
            return null;
        }
        $films = self::films($shop, $template);
        $picked = data_get($shop->template_options, 'film.key');
        if ($picked === 'none' || ! $films) {
            return null;
        }
        $key = is_string($picked) && isset($films[$picked]) ? $picked : array_key_first($films);
        $film = $films[$key];
        $own = (array) data_get($shop->template_options, 'film.headlines.'.$key, []);
        $last = count($film['headlines']) - 1;
        $tone = (array) ($film['tone'] ?? []);

        return [
            'film' => true, 'key' => $key, 'base' => $film['base'], 'count' => (int) $film['count'],
            'width' => (int) ($film['width'] ?? 1280), 'height' => (int) ($film['height'] ?? 720),
            'base_tall' => $film['base_tall'] ?? null, 'count_tall' => (int) ($film['count_tall'] ?? $film['count']),
            'chapters' => collect($film['headlines'])->values()->map(function ($line, $i) use ($own, $last, $tone, $shop) {
                $title = [];
                foreach (['ar', 'he', 'en'] as $lang) {
                    $mine = trim((string) ($own[$i][$lang] ?? ''));
                    // The owner writes a headline on one line; it is laid over two like the film's own.
                    $title[$lang] = $mine !== '' ? implode('|', array_filter(self::twoLines($mine), fn ($part) => $part !== '')) : $line[$lang];
                }

                return $tone + ['from' => (float) $line['from'], 'title' => $title]
                    + ($i === 0 ? ['kicker' => ['ar' => $shop->name, 'he' => $shop->name, 'en' => $shop->name]] : [])
                    + ($i === $last ? ['act' => 'browse'] : []);
            })->all(),
        ];
    }

    /** What the shop can make its own in the look it wears now: the option names of config/shop_templates.php. */
    public static function options(Shop $shop, ?string $template = null): array
    {
        return (array) (self::for($shop)[$template ?? self::active($shop)]['options'] ?? []);
    }

    /**
     * The shop's own touches for a look, ready to draw: its colour (with a text colour that reads on it), its two-line
     * welcome headline, its welcome sentence and the picture or video of its front. Empty where the shop set nothing.
     *
     * @return array{accent: ?string, on_accent: ?string, title: ?array{0: string, 1: string}, tagline: ?string, hero: ?array{type: string, url: string}}
     */
    public static function look(Shop $shop, ?string $locale = null): array
    {
        $options = (array) $shop->template_options;
        // The shop's words in the visitor's language when it wrote them, else the words it wrote first.
        $words = fn (string $key) => trim((string) (($locale && filled($options[$key.'_'.$locale] ?? null)) ? $options[$key.'_'.$locale] : ($options[$key] ?? '')));
        $accent = is_string($options['accent'] ?? null) && preg_match('/^#[0-9a-f]{6}$/i', $options['accent']) ? strtolower($options['accent']) : null;
        $onAccent = null;
        if ($accent) {
            [$r, $g, $b] = array_map(fn ($i) => hexdec(substr($accent, $i, 2)) / 255, [1, 3, 5]);
            // Dark words on a light colour, light words on a dark one.
            $onAccent = (0.2126 * $r + 0.7152 * $g + 0.0722 * $b) > 0.6 ? '#1d1712' : '#fbf6ec';
        }
        $title = $words('title');
        $hero = $options['hero'] ?? null;

        return [
            'accent' => $accent,
            'on_accent' => $onAccent,
            'title' => $title !== '' ? self::twoLines($title) : null,
            'tagline' => $words('tagline') !== '' ? $words('tagline') : null,
            'hero' => is_array($hero) && filled($hero['src'] ?? null) && in_array($hero['type'] ?? '', ['image', 'video'], true)
                ? ['type' => $hero['type'], 'url' => asset($hero['src'])] : null,
        ];
    }

    /** The largest file (in KB) the front picture or video can be: 20 MB, or less where the server takes less. */
    public static function heroLimitKb(): int
    {
        $bytes = function (string $value): int {
            $value = trim($value);
            $number = (float) $value;

            return (int) match (strtolower(substr($value, -1))) { 'g' => $number * 1024 ** 3, 'm' => $number * 1024 ** 2, 'k' => $number * 1024, default => $number };
        };
        $limits = array_filter([$bytes((string) ini_get('upload_max_filesize')), $bytes((string) ini_get('post_max_size'))], fn ($b) => $b > 0);
        // A little under the server's own limit: the form carries other fields too.
        $server = $limits ? (int) floor(min($limits) * 0.95 / 1024) : 20480;

        return max(1024, min(20480, $server));
    }

    /** A headline over two lines of about the same length, broken at a space. One word stays on one line. */
    public static function twoLines(string $text): array
    {
        $words = preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if (count($words) < 2) {
            return [$words[0] ?? '', ''];
        }
        $best = 1;
        $gap = PHP_INT_MAX;
        for ($i = 1; $i < count($words); $i++) {
            $diff = abs(mb_strlen(implode(' ', array_slice($words, 0, $i))) - mb_strlen(implode(' ', array_slice($words, $i))));
            if ($diff < $gap) {
                [$best, $gap] = [$i, $diff];
            }
        }

        return [implode(' ', array_slice($words, 0, $best)), implode(' ', array_slice($words, $best))];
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
