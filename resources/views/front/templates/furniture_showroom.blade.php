{{--
    The "showroom" look of a furniture shop's page: the piece itself, in 3D, is the page. At the top each chosen piece
    gets a screen of its own and turns as the customer scrolls, with its real measures drawn on it and its colours to
    try; one press puts it in the customer's room through the phone's camera (on a computer: a code to scan). Under it
    the whole catalogue by room, and the same basket and order as the classic page.
    Needs $shop, $categories, $uncategorizedProducts, $products, $showcase.
--}}
@php
    $locale = app()->getLocale();
    $t = match ($locale) {
        'he' => ['pieces' => 'הפריטים', 'plan' => 'עצבו את החדר', 'planLead' => 'בנו את החדר שלכם במידות שלו, סדרו בו את הפריטים, והזמינו את כולם יחד.', 'how' => 'איך זה עובד', 'welcome' => ['הבית שלך,', 'בגודל אמיתי.'], 'lead' => 'סובבו כל פריט, החליפו צבע, ובלחיצה אחת הציבו אותו בחדר שלכם דרך המצלמה.', 'browse' => 'לכל הפריטים', 'room' => 'ראו בחדר שלכם', 'add' => 'הוסיפו לסל', 'spin' => 'סובבו ביד', 'scroll' => 'גללו כדי לסובב', 'w' => 'רוחב', 'd' => 'עומק', 'h' => 'גובה', 'cm' => 'ס״מ', 'colour' => 'צבע', 'offer' => 'מבצע', 'all' => 'הכול', 'catalogue' => 'כל הפריטים, לפי חדר', 'in3d' => 'תלת־ממד', 'fitTitle' => 'ייכנס אצלי?', 'fitHint' => 'רוחב הקיר או הפינה בס״מ', 'fitYes' => 'נכנס, ונשארים :n ס״מ.', 'fitNo' => 'לא נכנס: חסרים :n ס״מ.', 'measures' => 'מידות', 'qrTitle' => 'סרקו בטלפון', 'qrText' => 'כוונו את מצלמת הטלפון לקוד, והפריט יופיע בחדר שלכם בגודל אמיתי.', 'basket' => 'הסל', 'empty' => 'הסל ריק. בחרו פריט שאהבתם.', 'total' => 'סה״כ', 'name' => 'השם שלך', 'phone' => 'טלפון או ווטסאפ', 'send' => 'שלחו הזמנה בווטסאפ', 'need' => 'כתבו שם וטלפון קודם.', 'close' => 'סגירה', 'added' => 'נוסף לסל', 'steps' => [['בחרו פריט', 'כל פריט עם הסימן תלת־ממד אפשר לסובב ולראות מכל צד.'], ['כוונו את המצלמה לרצפה', 'לחצו «ראו בחדר שלכם» והזיזו מעט את הטלפון.'], ['הפריט אצלכם, בגודל אמיתי', 'הסתובבו סביבו, בדקו שהוא נכנס, ואז הזמינו.']], 'howTitle' => 'ראו אותו בבית לפני שקונים', 'material' => 'חומר', 'promise' => ['מידות אמיתיות על הפריט', 'החלפת צבע בלחיצה', 'בחדר שלכם דרך המצלמה'], 'stores' => 'כל החנויות'],
        'en' => ['pieces' => 'Pieces', 'plan' => 'Design your room', 'planLead' => 'Build your room at its own size, lay the pieces out in it, and order them all together.', 'how' => 'How it works', 'welcome' => ['Your home,', 'at real size.'], 'lead' => 'Turn every piece, change its colour, and with one tap place it in your own room through the camera.', 'browse' => 'All pieces', 'room' => 'See it in your room', 'add' => 'Add to basket', 'spin' => 'Turn it by hand', 'scroll' => 'Scroll to turn', 'w' => 'Width', 'd' => 'Depth', 'h' => 'Height', 'cm' => 'cm', 'colour' => 'Colour', 'offer' => 'Offer', 'all' => 'All', 'catalogue' => 'Every piece, by room', 'in3d' => '3D', 'fitTitle' => 'Will it fit?', 'fitHint' => 'Width of your wall or corner, in cm', 'fitYes' => 'It fits, with :n cm to spare.', 'fitNo' => 'It does not fit: :n cm short.', 'measures' => 'Measures', 'qrTitle' => 'Scan with your phone', 'qrText' => 'Point your phone camera at the code and the piece appears in your room at real size.', 'basket' => 'Basket', 'empty' => 'Your basket is empty. Pick a piece you like.', 'total' => 'Total', 'name' => 'Your name', 'phone' => 'Phone or WhatsApp', 'send' => 'Send the order on WhatsApp', 'need' => 'Write your name and phone first.', 'close' => 'Close', 'added' => 'Added', 'steps' => [['Pick a piece', 'Any piece marked 3D can be turned and seen from every side.'], ['Point the camera at the floor', 'Tap "See it in your room" and move the phone a little.'], ['It stands in your room, at real size', 'Walk around it, check that it fits, then order.']], 'howTitle' => 'See it at home before you buy', 'material' => 'Material', 'promise' => ['Real measures on the piece', 'Change colour with a tap', 'In your room through the camera'], 'stores' => 'All shops'],
        default => ['pieces' => 'القطع', 'plan' => 'صمّم غرفتك', 'planLead' => 'ابنِ غرفتك بمقاسها، رتّب فيها القطع زي ما بدك، واطلبهم كلهم مرة وحدة.', 'how' => 'كيف بتشتغل', 'welcome' => ['بيتك،', 'بالحجم الحقيقي.'], 'lead' => 'لفّ كل قطعة، غيّر لونها، وبكبسة وحدة حطها بغرفتك من كاميرا تلفونك.', 'browse' => 'كل القطع', 'room' => 'شوفها بغرفتك', 'add' => 'ضيفها للسلة', 'spin' => 'لفّها بإيدك', 'scroll' => 'انزل والقطعة بتلف', 'w' => 'عرض', 'd' => 'عمق', 'h' => 'ارتفاع', 'cm' => 'سم', 'colour' => 'اللون', 'offer' => 'عرض', 'all' => 'الكل', 'catalogue' => 'كل القطع، حسب الغرفة', 'in3d' => 'مجسّمة', 'fitTitle' => 'بتركب عندي؟', 'fitHint' => 'عرض الحيط أو الزاوية بالسنتي', 'fitYes' => 'بتركب، وبيضل :n سم.', 'fitNo' => 'ما بتركب: ناقص :n سم.', 'measures' => 'المقاسات', 'qrTitle' => 'صوّر الكود بتلفونك', 'qrText' => 'وجّه كاميرا التلفون عالكود، والقطعة بتطلع بغرفتك بحجمها الحقيقي.', 'basket' => 'السلة', 'empty' => 'السلة فاضية. اختار قطعة عجبتك.', 'total' => 'المجموع', 'name' => 'اسمك', 'phone' => 'رقم الجوال أو واتساب', 'send' => 'ابعت الطلب عالواتساب', 'need' => 'اكتب الاسم ورقم الجوال أول.', 'close' => 'إغلاق', 'added' => 'انضافت', 'steps' => [['اختار قطعة', 'كل قطعة عليها «مجسّمة» بتقدر تلفها وتشوفها من كل الجهات.'], ['وجّه الكاميرا عالأرض', 'اكبس «شوفها بغرفتك» وحرّك التلفون شوي.'], ['القطعة عندك، بحجمها الحقيقي', 'لفّ حواليها، تأكد إنها بتركب، وبعدها اطلب.']], 'howTitle' => 'شوفها ببيتك قبل ما تشتري', 'material' => 'الخامة', 'promise' => ['المقاسات الحقيقية عالقطعة', 'غيّر اللون بكبسة', 'بغرفتك من الكاميرا'], 'stores' => 'كل المحلات'],
    };
    $look = \App\Support\ShopTemplates::look($shop, $locale);
    $title = $look['title'] ?? $t['welcome'];
    $tagline = $look['tagline'] ?? $t['lead'];
    $media = fn ($path) => filled($path) ? (\Illuminate\Support\Str::startsWith($path, ['http://', 'https://', 'storage/']) ? asset($path) : asset('storage/'.$path)) : null;
    $money = fn ($value) => rtrim(rtrim(number_format((float) $value, 2), '0'), '.');
    $qr = function (string $url) {
        $writer = new \BaconQrCode\Writer(new \BaconQrCode\Renderer\ImageRenderer(new \BaconQrCode\Renderer\RendererStyle\RendererStyle(220, 1), new \BaconQrCode\Renderer\Image\SvgImageBackEnd));

        return preg_replace('/^<\?xml[^>]*>\s*/', '', $writer->writeString($url));
    };
    // Everything the page's script needs about a piece. Pieces with a model lead.
    $pieces = $products->sortByDesc(fn ($p) => filled($p->model_3d) ? 1 : 0)->values()->map(function ($p) use ($media) {
        $attrs = (array) $p->catalog_attributes;
        $size = array_filter((array) $p->model_3d_size);

        return [
            'id' => $p->id, 'name' => $p->localized('name'), 'words' => $p->localized('description'),
            'price' => (float) ($p->discount_price ?: $p->price), 'was' => $p->discount_price ? (float) $p->price : null,
            'image' => $media($p->main_image), 'model' => $p->model_3d ? asset('storage/'.$p->model_3d) : null,
            'size' => $size ?: null, 'material' => $attrs['material'] ?? null,
            'colours' => array_values(array_filter((array) ($attrs['model_colors'] ?? []), fn ($c) => is_array($c) && filled($c['variant'] ?? null))),
            'ar' => $p->model_3d ? route('products.ar', $p) : null, 'room' => $p->category_id ?: 0,
        ];
    });
    $byId = $pieces->keyBy('id');
    $stage = $showcase->map(fn ($p) => $byId[$p->id])->values();
    // A piece's "story": pictures of it drawn ahead (it comes apart, changes colour, settles), played by the scroll,
    // with the page's colour and a giant headline changing chapter by chapter. When the shop has one, it opens the
    // page in place of the live 3D show (lighter on a phone, and the piece is still in 3D in its own sheet).
    $story = ($template ?? 'showroom') === 'showroom' ? data_get($shop->template_options, 'story') : null;
    $story = is_array($story) && filled($story['base'] ?? null) && ! empty($story['chapters']) && isset($byId[(int) ($story['product'] ?? 0)]) ? $story : null;
    // An opening "film" (config/shop_films.php): a short video cut into pictures (wide for computers, tall for phones)
    // that fills the whole first screen and is played by the scroll, with headlines over it. It is the page's opening
    // only: nothing is sold from it. When the look has one it comes first; ?open=story shows the piece's story instead.
    $film = ($film ?? null) && ! ($story && request('open') === 'story') ? $film : null;
    if ($film) {
        $story = $film;
    }
    if ($story) {
        $stage = collect();
    }
    $say = fn ($words) => is_array($words) ? ($words[$locale] ?? $words['ar'] ?? reset($words)) : (string) $words;
    $rooms = $categories->filter(fn ($c) => $c->products->isNotEmpty());
    // Two looks share this page: "showroom" (light; the piece in 3D or a film opens it) and "luxe" (a dark night
    // gallery: a film opens it and the pieces follow in a quiet, even grid).
    $layout = ($template ?? 'showroom') === 'luxe' ? 'luxe' : 'showroom';
    $accent = $look['accent'] ?? config('shop_templates.furniture_appliances.'.$layout.'.accent');
    $ground = config('shop_templates.furniture_appliances.'.$layout.'.ground', '#ebe5db');
    // The piece the "how it works" code opens: the first on the stage, else the first with a model.
    $arPiece = $stage->first() ?? $pieces->first(fn ($p) => filled($p['model']));
    $onAccent = $look['on_accent'] ?? ($layout === 'luxe' ? '#14110e' : '#fbf6ec');
    $css = 'templates/showroom/showroom.css';
    $js = 'templates/showroom/showroom.js';
    $whatsapp = preg_replace('/\D+/', '', (string) ($shop->whatsapp ?: $shop->phone));
@endphp
<!doctype html>
<html lang="{{ $locale }}" dir="{{ $locale === 'en' ? 'ltr' : 'rtl' }}">
<head>
    <meta charset="utf-8">
    {{-- The page says which it is, light or dark, so a phone browser's own "dark mode" does not repaint it. --}}
    <meta name="color-scheme" content="{{ $layout === 'luxe' ? 'dark' : 'light only' }}">
    <meta name="supported-color-schemes" content="light dark">
    <meta name="theme-color" content="{{ $ground }}">
    <meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
    @include('front.partials.merchant_pwa_head', ['pwaShop' => $shop])
    @include('front.partials.seo', [
        'title' => $shop->name,
        'description' => $shop->description ?: $tagline,
        'canonical' => route('furniture.store', $shop),
        'image' => $stage->first()['image'] ?? $media($shop->banner ?: $shop->logo),
        'schema' => ['@context' => 'https://schema.org', '@type' => 'FurnitureStore', 'name' => $shop->name, 'url' => route('furniture.store', $shop), 'telephone' => $shop->phone],
    ])
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700;800{{ $layout === 'luxe' ? '&family=El+Messiri:wght@500;600;700&family=Frank+Ruhl+Libre:wght@500;700&family=Cormorant+Garamond:wght@500;600;700' : '' }}&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset($css).'?v='.filemtime(public_path($css)) }}">
    @if($layout === 'luxe')<link rel="stylesheet" href="{{ asset('templates/luxe/luxe.css').'?v='.filemtime(public_path('templates/luxe/luxe.css')) }}">@endif
    @include('front.partials.catalog_checkout')
</head>
<body class="sr{{ $layout === 'luxe' ? ' lx' : '' }}" data-template="{{ $layout }}" style="--sr-accent: {{ $accent }}; --sr-on-accent: {{ $onAccent }};">
<header class="sr-bar" id="srBar">
    <a class="sr-brand" href="{{ $shop->publicUrl() }}">@if($shop->logo)<img src="{{ $media($shop->logo) }}" alt="">@endif<span>{{ $shop->name }}</span></a>
    <nav class="sr-nav"><a href="#srCatalog">{{ $t['pieces'] }}</a>@if($arPiece)<a href="#srHow">{{ $t['how'] }}</a><a class="sr-nav-plan" href="{{ route('furniture.planner', $shop) }}">{{ $t['plan'] }}</a>@endif</nav>
    <div class="sr-tools">
        <div class="sr-lang">
            @foreach(['ar' => 'ع', 'he' => 'ע', 'en' => 'EN'] as $code => $short)
                <a href="{{ route('lang.switch', ['locale' => $code, 'return_to' => request()->getRequestUri()]) }}" lang="{{ $code }}" hreflang="{{ $code }}" @class(['on' => $locale === $code])>{{ $short }}</a>
            @endforeach
        </div>
        <button class="sr-basket" id="cartButton" type="button" aria-label="{{ $t['basket'] }}"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 8h12l-1 12H7L6 8Z"/><path d="M9 8V6a3 3 0 0 1 6 0v2"/></svg><b id="cartCount">0</b></button>
    </div>
</header>

<main>
@if($story)
    @php $isFilm = ! empty($story['film']); $hero = $isFilm ? ['id' => 0, 'name' => $shop->name, 'price' => 0] : $byId[(int) $story['product']]; @endphp
    @php
        // The pictures keep their names when a film is cut again, so their address carries the time they were made:
        // a browser never mixes an old cut's pictures into a new one.
        $cutAt = fn ($base) => @filemtime(public_path($base.'000.webp')) ?: 1;
    @endphp
    <section @class(['st', 'st-film' => $isFilm]) id="stStory" data-base="{{ asset($story['base']) }}" data-count="{{ (int) $story['count'] }}" data-v="{{ $cutAt($story['base']) }}"
        @if($isFilm) data-w="{{ (int) ($story['width'] ?? 1280) }}" data-h="{{ (int) ($story['height'] ?? 720) }}"
            @if(filled($story['base_tall'] ?? null)) data-base-tall="{{ asset($story['base_tall']) }}" data-v-tall="{{ $cutAt($story['base_tall']) }}" data-count-tall="{{ (int) ($story['count_tall'] ?? $story['count']) }}" @endif @endif
        style="--st-n: {{ count($story['chapters']) }};@if($isFilm) --st-r: {{ round(($story['width'] ?? 1280) / max(1, $story['height'] ?? 720), 4) }};@endif" aria-label="{{ $hero['name'] }}">
        <div class="st-pin">
            <canvas class="st-canvas" id="stCanvas" width="{{ $isFilm ? (int) ($story['width'] ?? 1280) : 800 }}" height="{{ $isFilm ? (int) ($story['height'] ?? 720) : 800 }}" role="img" aria-label="{{ $hero['name'] }}"></canvas>
            <div class="st-words">
                @foreach($story['chapters'] as $i => $chapter)
                    @php $lines = array_values(array_filter(array_map('trim', explode('|', $say($chapter['title'] ?? ''))))); @endphp
                    <article @class(['st-ch', 'on' => $i === 0]) data-from="{{ $chapter['from'] ?? 0 }}" data-bg="{{ $chapter['bg'] ?? '#ebe5db' }}" data-ink="{{ $chapter['ink'] ?? '#1d1a16' }}" data-accent="{{ $chapter['accent'] ?? $accent }}">
                        @if(! empty($chapter['kicker']))<p class="st-kicker">{{ $say($chapter['kicker']) }}</p>@endif
                        <{{ $i === 0 ? 'h1' : 'h2' }} class="st-title">@foreach($lines as $line)<span>{{ $line }}</span>@endforeach</{{ $i === 0 ? 'h1' : 'h2' }}>
                        @if(! empty($chapter['text']))<p class="st-text">{{ $say($chapter['text']) }}</p>@endif
                        @if(($chapter['act'] ?? null) === 'room')
                            <div class="sr-actions">
                                <button class="sr-btn" type="button" data-ar="{{ $hero['id'] }}"><i class="sr-ico-ar" aria-hidden="true"></i>{{ $t['room'] }}</button>
                                <button class="sr-btn sr-ghost" type="button" data-add="{{ $hero['id'] }}">{{ $t['add'] }} · {{ $money($hero['price']) }} ₪</button>
                            </div>
                        @elseif(($chapter['act'] ?? null) === 'browse')
                            <div class="sr-actions"><a class="sr-btn" href="#srCatalog">{{ match ($locale) { 'he' => 'לכל הפריטים', 'en' => 'See the pieces', default => 'شوف القطع' } }}</a></div>
                        @elseif(($chapter['act'] ?? null) === 'open')
                            <div class="sr-actions"><button class="sr-btn sr-ghost" type="button" data-open="{{ $hero['id'] }}">{{ $t['spin'] }}</button></div>
                        @endif
                    </article>
                @endforeach
            </div>
            <div class="st-bar" aria-hidden="true"><i id="stBarFill"></i></div>
            {{-- A hand that shows the way: people stopped here not knowing the page continues below. --}}
            <p class="st-hand" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M22 14a8 8 0 0 1-8 8"/><path d="M18 11v-1a2 2 0 0 0-2-2a2 2 0 0 0-2 2"/><path d="M14 10V9a2 2 0 0 0-2-2a2 2 0 0 0-2 2v1"/><path d="M10 9.5V4a2 2 0 0 0-2-2a2 2 0 0 0-2 2v10"/><path d="M18 11a2 2 0 1 1 4 0v3a8 8 0 0 1-8 8h-2c-2.8 0-4.5-.86-5.99-2.34l-3.6-3.6a2 2 0 0 1 2.83-2.82L7 15"/></svg>
                <span class="st-hand-wheel">{{ match ($locale) { 'he' => 'גללו למטה כדי לראות את הפריטים', 'en' => 'Scroll down to see the pieces', default => 'انزل لتحت لتشوف القطع' } }}</span>
                <span class="st-hand-touch">{{ match ($locale) { 'he' => 'החליקו למעלה כדי לראות את הפריטים', 'en' => 'Swipe up to see the pieces', default => 'اسحب لفوق لتشوف القطع' } }}</span>
            </p>
        </div>
    </section>
    <section class="sr-promise" aria-hidden="true">@foreach($t['promise'] as $line)<span>{{ $line }}</span>@endforeach</section>
@elseif($stage->isNotEmpty())
    <section class="sr-show" id="srShow" style="--sr-n: {{ $stage->count() + 1 }}" aria-label="{{ $shop->name }}">
        <div class="sr-pin">
            <div class="sr-ring" aria-hidden="true"></div>
            <div class="sr-stage">
                <model-viewer id="srModel" src="{{ $stage[0]['model'] }}" poster="{{ $stage[0]['image'] }}" alt="{{ $stage[0]['name'] }}"
                    ar ar-modes="webxr scene-viewer quick-look" ar-placement="floor" ar-scale="fixed" loading="eager" reveal="auto"
                    camera-orbit="-35deg 72deg 105%" field-of-view="26deg" min-field-of-view="26deg" max-field-of-view="26deg" min-camera-orbit="-Infinity 0deg 0m" max-camera-orbit="Infinity 180deg 100m" interpolation-decay="90" shadow-intensity="1.1" shadow-softness=".9"
                    environment-image="neutral" interaction-prompt="none" disable-zoom>
                    <span slot="ar-button"></span>
                    <span slot="progress-bar"></span>
                </model-viewer>
                <img class="sr-wait" id="srWait" src="{{ $stage[0]['image'] }}" alt="" aria-hidden="true">
                <svg class="sr-lines" aria-hidden="true"></svg>
            </div>
            <div class="sr-words">
                <article class="sr-chapter sr-front on" data-chapter="0">
                    <p class="sr-kicker">{{ $shop->city ?: $shop->name }}</p>
                    <h1><span>{{ $title[0] }}</span>@if($title[1] !== '')<span>{{ $title[1] }}</span>@endif</h1>
                    <p class="sr-lead">{{ $tagline }}</p>
                    <div class="sr-actions">
                        <button class="sr-btn" type="button" data-ar="{{ $stage[0]['id'] }}"><i class="sr-ico-ar" aria-hidden="true"></i>{{ $t['room'] }}</button>
                        <a class="sr-btn sr-ghost" href="#srCatalog">{{ $t['browse'] }}</a>
                    </div>
                </article>
                @foreach($stage as $i => $piece)
                    <article class="sr-chapter" data-chapter="{{ $i + 1 }}" data-piece="{{ $piece['id'] }}">
                        <p class="sr-kicker"><b>{{ str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT) }}</b> / {{ str_pad((string) $stage->count(), 2, '0', STR_PAD_LEFT) }}@if($piece['was'])<em>{{ $t['offer'] }}</em>@endif</p>
                        <h2>{{ $piece['name'] }}</h2>
                        @if($piece['words'])<p class="sr-lead">{{ $piece['words'] }}</p>@endif
                        <p class="sr-price">{{ $money($piece['price']) }} <small>₪</small>@if($piece['was'])<s>{{ $money($piece['was']) }}</s>@endif</p>
                        @if($piece['colours'])
                            <div class="sr-swatches" role="group" aria-label="{{ $t['colour'] }}">
                                @foreach($piece['colours'] as $n => $colour)
                                    <button type="button" data-colour="{{ $colour['variant'] }}" data-colour-name="{{ $colour['name'] ?? $colour['variant'] }}" style="--c: {{ $colour['hex'] ?? '#999' }}" @class(['on' => $n === 0]) aria-label="{{ $colour['name'] ?? $colour['variant'] }}"></button>
                                @endforeach
                                <span data-colour-label>{{ $piece['colours'][0]['name'] ?? '' }}</span>
                            </div>
                        @endif
                        <div class="sr-actions">
                            <button class="sr-btn" type="button" data-ar="{{ $piece['id'] }}"><i class="sr-ico-ar" aria-hidden="true"></i>{{ $t['room'] }}</button>
                            <button class="sr-btn sr-ghost" type="button" data-add="{{ $piece['id'] }}">{{ $t['add'] }}</button>
                            <button class="sr-link" type="button" data-open="{{ $piece['id'] }}">{{ $t['spin'] }}</button>
                        </div>
                    </article>
                @endforeach
            </div>
            <ol class="sr-dots" aria-hidden="true">@for($i = 0; $i <= $stage->count(); $i++)<li @class(['on' => $i === 0])></li>@endfor</ol>
            <p class="sr-hint" aria-hidden="true"><i></i>{{ $t['scroll'] }}</p>
        </div>
    </section>
    <section class="sr-promise" aria-hidden="true">@foreach($t['promise'] as $line)<span>{{ $line }}</span>@endforeach</section>
@else
    <section class="sr-plain">
        <p class="sr-kicker">{{ $shop->city ?: $shop->name }}</p>
        <h1><span>{{ $title[0] }}</span>@if($title[1] !== '')<span>{{ $title[1] }}</span>@endif</h1>
        <p class="sr-lead">{{ $look['tagline'] ?? $shop->description }}</p>
    </section>
@endif

@if($arPiece)
    <section class="sr-plan">
        <div><h2>{{ $t['plan'] }}</h2><p>{{ $t['planLead'] }}</p></div>
        <a class="sr-btn" href="{{ route('furniture.planner', $shop) }}">{{ $t['plan'] }}</a>
    </section>
@endif

    @php
        // One piece in the catalogue: its picture (opens its sheet), name, measures, price and the "+" of the basket.
        $card = function (array $piece) use ($t, $money) {
            $measures = $piece['size'] ? collect(['w', 'd', 'h'])->map(fn ($k) => isset($piece['size'][$k]) ? $money($piece['size'][$k]) : null)->filter()->implode(' × ').' '.$t['cm'] : ($piece['material'] ?? '');

            return view('front.templates.partials.furniture_card', ['piece' => $piece, 't' => $t, 'money' => $money, 'measures' => $measures])->render();
        };
    @endphp
    <section class="sr-catalog" id="srCatalog">
        <header class="sr-head">
            <h2>{{ $t['catalogue'] }}</h2>
            @if($rooms->count() > 1 && $layout !== 'luxe')
                <div class="sr-rooms" role="tablist">
                    <button type="button" class="on" data-room="all">{{ $t['all'] }}</button>
                    @foreach($rooms as $room)<button type="button" data-room="{{ $room->id }}">{{ $room->localized('name') }}</button>@endforeach
                </div>
            @endif
        </header>
        @if($layout === 'luxe')
            {{-- The gallery hall: each room is one row that slides sideways, every piece standing under its own light. --}}
            @php
                $halls = $rooms->map(fn ($room) => ['name' => $room->localized('name'), 'pieces' => $pieces->where('room', $room->id)->values()])
                    ->push(['name' => $rooms->isEmpty() ? '' : $t['all'], 'pieces' => $pieces->reject(fn ($p) => $rooms->contains('id', $p['room']))->values()])
                    ->filter(fn ($hall) => $hall['pieces']->isNotEmpty())->values();
            @endphp
            @foreach($halls as $hall)
                <section class="lx-hall">
                    <header class="lx-hall-head">
                        @if($hall['name'] !== '')<h3>{{ $hall['name'] }}</h3>@endif
                        <span>{{ $hall['pieces']->count() }}</span>
                        @php $seeAll = match ($locale) { 'he' => ['הצג הכול', 'פחות'], 'en' => ['See all', 'Less'], default => ['شوف الكل', 'أقل'] }; @endphp
                        <button type="button" class="lx-all" data-hall-all data-more="{{ $seeAll[0] }}" data-less="{{ $seeAll[1] }}" aria-expanded="false">{{ $seeAll[0] }}</button>
                        <div class="lx-arrows" aria-hidden="true"><button type="button" data-rail="-1" tabindex="-1">‹</button><button type="button" data-rail="1" tabindex="-1">›</button></div>
                    </header>
                    <div class="lx-rail">
                        @foreach($hall['pieces'] as $piece){!! $card($piece) !!}@endforeach
                    </div>
                </section>
            @endforeach
        @else
            <div class="sr-grid">
                @foreach($pieces as $piece){!! $card($piece) !!}@endforeach
            </div>
        @endif
    </section>

@if($arPiece)
    <section class="sr-how" id="srHow">
        <div class="sr-how-words">
            <h2>{{ $t['howTitle'] }}</h2>
            <ol>@foreach($t['steps'] as $step)<li><b>{{ $step[0] }}</b><span>{{ $step[1] }}</span></li>@endforeach</ol>
        </div>
        <div class="sr-how-code">
            <div class="sr-code">{!! $qr($arPiece['ar']) !!}</div>
            <p><b>{{ $t['qrTitle'] }}</b>{{ $arPiece['name'] }}</p>
        </div>
    </section>
@endif
</main>

<footer class="sr-foot">
    <strong>{{ $shop->name }}</strong>
    <span>{{ collect([$shop->city, $shop->address])->filter()->implode(' · ') }}</span>
    @if($whatsapp)<a href="https://wa.me/{{ $whatsapp }}" rel="noopener">WhatsApp</a>@endif
    <a href="{{ route('home') }}">{{ $t['stores'] }}</a>
</footer>

{{-- One piece, up close: turn it by hand, its colours, its measures, "will it fit", the room view. --}}
<div class="sr-layer" id="srSheet" hidden>
    <section class="sr-sheet" role="dialog" aria-modal="true" aria-labelledby="srSheetName">
        <button class="sr-close" type="button" data-close aria-label="{{ $t['close'] }}">×</button>
        <div class="sr-sheet-view">
            <model-viewer id="srSheetModel" ar ar-modes="webxr scene-viewer quick-look" ar-placement="floor" ar-scale="fixed" camera-controls touch-action="pan-y"
                camera-orbit="-35deg 76deg 105%" field-of-view="26deg" shadow-intensity="1.1" shadow-softness=".9" environment-image="neutral" interaction-prompt="auto" hidden>
                <span slot="ar-button"></span>
            </model-viewer>
            <svg class="sr-lines" aria-hidden="true"></svg>
            <img id="srSheetPhoto" alt="" hidden>
            <button class="sr-chip" type="button" id="srSheetMeasures" hidden>{{ $t['measures'] }}</button>
        </div>
        <div class="sr-sheet-words">
            <p class="sr-sheet-room" id="srSheetRoom" hidden></p>
            <h2 id="srSheetName"></h2>
            <p class="sr-price" id="srSheetPrice"></p>
            <p class="sr-lead" id="srSheetWords"></p>
            <dl class="sr-facts" id="srSheetFacts"></dl>
            <div class="sr-swatches" id="srSheetColours" role="group" aria-label="{{ $t['colour'] }}" hidden></div>
            <form class="sr-fit" id="srFit" hidden>
                <label for="srFitInput">{{ $t['fitTitle'] }}</label>
                <div><input id="srFitInput" type="number" inputmode="numeric" min="1" max="2000" placeholder="{{ $t['fitHint'] }}"><span>{{ $t['cm'] }}</span></div>
                <p id="srFitResult" role="status" aria-live="polite"></p>
            </form>
            <div class="sr-actions">
                <button class="sr-btn" type="button" id="srSheetAr" hidden><i class="sr-ico-ar" aria-hidden="true"></i>{{ $t['room'] }}</button>
                <button class="sr-btn sr-ghost" type="button" id="srSheetAdd">{{ $t['add'] }}</button>
            </div>
            {{-- Other pieces of the same room: one press moves to the next piece without closing. --}}
            <div class="sr-sheet-more" id="srSheetMore" hidden>
                <h3>{{ match ($locale) { 'he' => 'עוד מאותו החדר', 'en' => 'More from this room', default => 'من نفس الغرفة' } }}</h3>
                <div id="srSheetMoreList"></div>
            </div>
        </div>
    </section>
</div>

{{-- On a computer there is no camera to walk around with: the room view is a code to scan with the phone. --}}
<div class="sr-layer" id="srQr" hidden>
    <section class="sr-qr" role="dialog" aria-modal="true" aria-labelledby="srQrTitle">
        <button class="sr-close" type="button" data-close aria-label="{{ $t['close'] }}">×</button>
        <div class="sr-code" id="srQrCode"></div>
        <h2 id="srQrTitle">{{ $t['qrTitle'] }}</h2>
        <p>{{ $t['qrText'] }}</p>
        <strong id="srQrName"></strong>
        <a class="sr-link" id="srQrLink" href="#">{{ $t['room'] }} ↗</a>
    </section>
</div>

<div class="sr-layer" id="cartLayer" hidden>
    <section class="sr-cart" role="dialog" aria-modal="true" aria-labelledby="srCartTitle">
        <button class="sr-close" type="button" data-close aria-label="{{ $t['close'] }}">×</button>
        <h2 id="srCartTitle">{{ $t['basket'] }}</h2>
        <div class="sr-cart-items" id="cartItems"></div>
        <div class="sr-cart-total"><span>{{ $t['total'] }}</span><b id="sheetTotal">0 ₪</b></div>
        @include('front.partials.loyalty_hint', ['total' => '#sheetTotal'])
        <div class="sr-cart-fields"><input id="customerName" autocomplete="name" placeholder="{{ $t['name'] }}"><input id="customerPhone" inputmode="tel" autocomplete="tel" placeholder="{{ $t['phone'] }}"></div>
        <button class="sr-btn sr-send" id="sendOrder" type="button">{{ $t['send'] }}</button>
    </section>
</div>
<div class="sr-toast" id="srToast" role="status" aria-live="polite"></div>

<script type="application/json" id="srData">{!! json_encode([
    'pieces' => $pieces->map(fn ($p) => $p + ['qr' => $p['ar'] ? $qr($p['ar']) : null])->keyBy('id'),
    'stage' => $stage->pluck('id'),
    'rooms' => $rooms->mapWithKeys(fn ($room) => [$room->id => $room->localized('name')]),
    't' => collect($t)->only(['w', 'd', 'h', 'cm', 'fitYes', 'fitNo', 'empty', 'need', 'added', 'material', 'measures', 'colour']),
], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
<script type="module" src="{{ asset('vendor/model-viewer/model-viewer.min.js') }}"></script>
<script src="{{ asset($js).'?v='.filemtime(public_path($js)) }}" defer></script>
@if($story)<script src="{{ asset('templates/showroom/story.js').'?v='.filemtime(public_path('templates/showroom/story.js')) }}" defer></script>@endif
@if($layout === 'luxe')<script src="{{ asset('templates/luxe/luxe.js').'?v='.filemtime(public_path('templates/luxe/luxe.js')) }}" defer></script>@endif
<script src="{{ asset('ar-pin.js').'?v='.filemtime(public_path('ar-pin.js')) }}" defer></script>
@include('front.partials.page_share', ['title' => $shop->name, 'url' => $shop->publicUrl()])
</body>
</html>
