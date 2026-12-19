{{--
    Ozman's drinks as a shop of their own: a wholesale page for shop owners. Everyone sees the drinks, what they are
    sold by, and who distributes them; a signed-in shop also sees its prices and orders, and the order goes to the
    distributor that shop is linked to.
    Needs $shop, $categories, $units, $agents, $distributors, $merchant, $merchantDistributor, $preview, $seesPrices.
--}}
@php
    $locale = app()->getLocale();
    $t = match ($locale) {
        'he' => [
            'kicker' => 'סיטונאות לבעלי חנויות', 'title' => ['ממלאים את המדף', 'מ-Ozman.'], 'lead' => 'קולה ומשקאות אנרגיה במחיר סיטונאי, מגיעים אליכם מהמפיץ הקרוב.',
            'order' => 'הזמינו לחנות', 'login' => 'כניסת חנות', 'register' => 'רשמו את החנות', 'drinks' => 'המשקאות', 'how' => 'איך זה עובד', 'network' => 'מפיצים וסוכנים',
            'unit' => ['package' => 'אריזה', 'carton' => 'קרטון', 'pallet' => 'משטח'], 'soldBy' => 'נמכר לפי', 'locked' => 'מחירי סיטונאות לבעלי חנויות בלבד',
            'facts' => ['מפיצים', 'סוגי משקאות', 'יחידות מכירה'], 'steps' => [['רשמו את החנות', 'פעם אחת: שם החנות, תיק מס ומיקום.'], ['בחרו כמויות', 'אריזה, קרטון או משטח, במחיר החנות שלכם.'], ['המפיץ מגיע אליכם', 'ההזמנה נשלחת למפיץ המקושר לחנות.']],
            'networkLead' => 'מי מביא את Ozman לאזור שלכם.', 'near' => 'סדרו לפי הקרוב אליי', 'call' => 'התקשרו', 'wa' => 'וואטסאפ', 'map' => 'מפה', 'agent' => 'סוכן', 'distributor' => 'מפיץ', 'km' => 'ק"מ',
            'basket' => 'ההזמנה', 'items' => 'פריטים', 'total' => 'סה"כ', 'review' => 'לסיכום ההזמנה', 'send' => 'שלחו את ההזמנה', 'sending' => 'שולח…', 'close' => 'סגירה', 'empty' => 'עוד לא בחרתם כמויות.',
            'to' => 'ההזמנה תישלח למפיץ', 'done' => 'ההזמנה התקבלה', 'number' => 'מספר הזמנה', 'doneLead' => 'המפיץ ייצור איתכם קשר לתיאום האספקה.', 'again' => 'הזמנה נוספת',
            'noLink' => 'החנות עדיין לא מקושרת למפיץ פעיל. צרו איתנו קשר ונקשר אותה.', 'previewNote' => 'תצוגת מנהל: רואים את מחירי החנויות, הזמנה רק מחשבון חנות.', 'hello' => 'שלום', 'failed' => 'לא הצלחנו לשלוח. נסו שוב.', 'scroll' => 'גללו למטה למשקאות', 'swipe' => 'החליקו למעלה למשקאות', 'none' => 'עוד אין משקאות להצגה.',
        ],
        'en' => [
            'kicker' => 'Wholesale for shop owners', 'title' => ['Stock your shelves', 'with Ozman.'], 'lead' => 'Cola and energy drinks at wholesale prices, delivered by your nearest distributor.',
            'order' => 'Order for your shop', 'login' => 'Shop sign in', 'register' => 'Register your shop', 'drinks' => 'The drinks', 'how' => 'How it works', 'network' => 'Distributors & agents',
            'unit' => ['package' => 'Pack', 'carton' => 'Carton', 'pallet' => 'Pallet'], 'soldBy' => 'Sold by', 'locked' => 'Wholesale prices are for shop owners',
            'facts' => ['distributors', 'drinks', 'ways to buy'], 'steps' => [['Register your shop', 'Once: shop name, tax file and location.'], ['Pick your quantities', 'Pack, carton or pallet, at your shop\'s price.'], ['The distributor delivers', 'The order goes to the distributor linked to your shop.']],
            'networkLead' => 'Who brings Ozman to your area.', 'near' => 'Sort by nearest to me', 'call' => 'Call', 'wa' => 'WhatsApp', 'map' => 'Map', 'agent' => 'Agent', 'distributor' => 'Distributor', 'km' => 'km',
            'basket' => 'Your order', 'items' => 'items', 'total' => 'Total', 'review' => 'Review the order', 'send' => 'Send the order', 'sending' => 'Sending…', 'close' => 'Close', 'empty' => 'No quantities chosen yet.',
            'to' => 'The order goes to distributor', 'done' => 'Order received', 'number' => 'Order number', 'doneLead' => 'The distributor will contact you to arrange delivery.', 'again' => 'Another order',
            'noLink' => 'Your shop is not linked to an active distributor yet. Contact us and we will link it.', 'previewNote' => 'Admin preview: you see shop prices; ordering needs a shop account.', 'hello' => 'Hello', 'failed' => 'Could not send. Try again.', 'scroll' => 'Scroll down to the drinks', 'swipe' => 'Swipe up to the drinks', 'none' => 'No drinks to show yet.',
        ],
        default => [
            'kicker' => 'جملة لأصحاب المحلات', 'title' => ['عبّي رفوفك', 'من أوزمان.'], 'lead' => 'كولا ومشروبات طاقة بسعر الجملة، بتوصلك من أقرب موزع.',
            'order' => 'اطلب لمحلك', 'login' => 'دخول المحل', 'register' => 'سجّل محلك', 'drinks' => 'المشروبات', 'how' => 'كيف بتشتغل', 'network' => 'الموزعين والوكلاء',
            'unit' => ['package' => 'العبوة', 'carton' => 'الكرتونة', 'pallet' => 'المشطاح'], 'soldBy' => 'بينباع بـ', 'locked' => 'أسعار الجملة لأصحاب المحلات بس',
            'facts' => ['موزّع', 'صنف', 'طرق شراء'], 'steps' => [['سجّل محلك', 'مرة وحدة: اسم المحل، الملف الضريبي، والموقع.'], ['اختار الكميات', 'عبوة، كرتونة أو مشطاح، بسعر محلك.'], ['الموزع بيوصلك', 'الطلب بيروح للموزع المربوط بمحلك.']],
            'networkLead' => 'مين بيوصّل أوزمان لمنطقتك.', 'near' => 'رتّبهم حسب الأقرب إلي', 'call' => 'اتصل', 'wa' => 'واتساب', 'map' => 'الخريطة', 'agent' => 'وكيل', 'distributor' => 'موزّع', 'km' => 'كم',
            'basket' => 'طلبك', 'items' => 'صنف', 'total' => 'المجموع', 'review' => 'راجع الطلب', 'send' => 'ابعت الطلب', 'sending' => 'عم نبعت…', 'close' => 'إغلاق', 'empty' => 'لسا ما اخترت كميات.',
            'to' => 'الطلب بيروح للموزع', 'done' => 'وصل طلبك', 'number' => 'رقم الطلب', 'doneLead' => 'الموزع رح يتواصل معك لترتيب التوصيل.', 'again' => 'طلب جديد',
            'noLink' => 'محلك لسا مش مربوط بموزع فعّال. تواصل معنا وبنربطه.', 'previewNote' => 'معاينة المدير: شايف أسعار المحلات، والطلب بحساب محل بس.', 'hello' => 'أهلين', 'failed' => 'ما قدرنا نبعت الطلب. جرّب مرة تانية.', 'scroll' => 'انزل لتحت لتشوف المشروبات', 'swipe' => 'اسحب لفوق لتشوف المشروبات', 'none' => 'لسا ما في مشروبات للعرض.',
        ],
    };
    $media = fn ($path) => filled($path) ? (\Illuminate\Support\Str::startsWith($path, ['http://', 'https://', 'storage/']) ? asset($path) : asset('storage/'.$path)) : null;
    $money = fn ($value) => rtrim(rtrim(number_format((float) $value, 2), '0'), '.');
    $digits = fn ($phone) => preg_replace('/[^0-9+]/', '', (string) $phone);
    $wa = function ($phone) use ($digits) {
        $n = ltrim($digits($phone), '+');
        if ($n === '') return null;
        if (str_starts_with($n, '0')) $n = '972'.substr($n, 1);

        return 'https://wa.me/'.$n;
    };
    $products = $categories->flatMap->products;
    // Each section of drinks wears its own colour.
    $tones = ['#ff3b30', '#c6f432', '#35c7ff', '#ffb020'];
    $here = request()->getRequestUri();
    $canOrder = $merchant && $merchantDistributor;
    $heroShots = $products->filter(fn ($p) => filled($p->main_image))->take(3)->values();
    $network = $agents->map(fn ($a) => ['kind' => 'agent', 'row' => $a])->concat($distributors->map(fn ($d) => ['kind' => 'distributor', 'row' => $d]));
    $css = 'templates/drinks/drinks.css';
    $js = 'templates/drinks/drinks.js';
@endphp
<!doctype html>
<html lang="{{ $locale }}" dir="{{ $locale === 'en' ? 'ltr' : 'rtl' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#0a0a0c">
    <meta name="color-scheme" content="dark">
    <title>{{ $shop->name }} · {{ $t['kicker'] }}</title>
    <meta name="description" content="{{ $t['lead'] }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Rubik:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset($css).'?v='.filemtime(public_path($css)) }}">
</head>
<body class="dk">
<header class="dk-bar">
    <a class="dk-brand" href="{{ route('ozman.drinks') }}">@if($shop->logo)<img src="{{ $media($shop->logo) }}" alt="">@endif<span>{{ $shop->name }}</span></a>
    <nav class="dk-nav"><a href="#dkDrinks">{{ $t['drinks'] }}</a><a href="#dkHow">{{ $t['how'] }}</a><a href="#dkNetwork">{{ $t['network'] }}</a></nav>
    <div class="dk-tools">
        <div class="dk-lang">
            @foreach(['ar' => 'ع', 'he' => 'ע', 'en' => 'EN'] as $code => $short)
                <a href="{{ route('lang.switch', ['locale' => $code, 'return_to' => $here]) }}" lang="{{ $code }}" hreflang="{{ $code }}" @class(['on' => $locale === $code])>{{ $short }}</a>
            @endforeach
        </div>
        @if($merchant)
            <span class="dk-who" title="{{ $merchant->name }}"><i aria-hidden="true"></i>{{ $merchant->name }}</span>
        @elseif(! $preview)
            <a class="dk-btn dk-small" href="{{ route('merchant.login', ['redirect' => $here]) }}">{{ $t['login'] }}</a>
        @endif
    </div>
</header>

<main>
    <section class="dk-hero">
        <div class="dk-fizz" aria-hidden="true">@for($i = 0; $i < 14; $i++)<i style="--x: {{ ($i * 37 + 11) % 100 }}%; --s: {{ 6 + ($i * 7) % 16 }}px; --d: {{ 5 + ($i * 3) % 7 }}s; --w: {{ ($i * 5) % 9 }}s"></i>@endfor</div>
        <div class="dk-hero-words">
            <p class="dk-kicker">{{ $t['kicker'] }}</p>
            <h1><span>{{ $t['title'][0] }}</span><span>{{ $t['title'][1] }}</span></h1>
            <p class="dk-lead">{{ $t['lead'] }}</p>
            <div class="dk-actions">
                @if($merchant || $preview)
                    <a class="dk-btn" href="#dkDrinks">{{ $t['order'] }}</a>
                @else
                    <a class="dk-btn" href="{{ route('merchant.register', ['redirect' => $here]) }}">{{ $t['register'] }}</a>
                    <a class="dk-btn dk-ghost" href="{{ route('merchant.login', ['redirect' => $here]) }}">{{ $t['login'] }}</a>
                @endif
            </div>
            @if($merchant)<p class="dk-note">{{ $t['hello'] }} {{ $merchant->name }}. {{ $canOrder ? $t['to'].' '.$merchantDistributor->name.'.' : $t['noLink'] }}</p>@endif
            @if($preview)<p class="dk-note">{{ $t['previewNote'] }}</p>@endif
        </div>
        <div class="dk-hero-shot" aria-hidden="true">
            <b class="dk-halo"></b>
            @foreach($heroShots as $i => $p)<img class="dk-can dk-can-{{ $i }}" src="{{ $media($p->main_image) }}" alt="">@endforeach
        </div>
        <p class="dk-hand" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M22 14a8 8 0 0 1-8 8"/><path d="M18 11v-1a2 2 0 0 0-2-2a2 2 0 0 0-2 2"/><path d="M14 10V9a2 2 0 0 0-2-2a2 2 0 0 0-2 2v1"/><path d="M10 9.5V4a2 2 0 0 0-2-2a2 2 0 0 0-2 2v10"/><path d="M18 11a2 2 0 1 1 4 0v3a8 8 0 0 1-8 8h-2c-2.8 0-4.5-.86-5.99-2.34l-3.6-3.6a2 2 0 0 1 2.83-2.82L7 15"/></svg>
            <span class="dk-hand-wheel">{{ $t['scroll'] }}</span><span class="dk-hand-touch">{{ $t['swipe'] }}</span>
        </p>
    </section>

    <section class="dk-facts" aria-hidden="true">
        <div><b>{{ $distributors->count() + $agents->count() }}</b><span>{{ $t['facts'][0] }}</span></div>
        <div><b>{{ $products->count() }}</b><span>{{ $t['facts'][1] }}</span></div>
        <div><b>{{ collect($units)->flatten(1)->pluck('key')->unique()->count() }}</b><span>{{ $t['facts'][2] }}</span></div>
    </section>

    <section class="dk-drinks" id="dkDrinks">
        <header class="dk-head">
            <h2>{{ $t['drinks'] }}</h2>
            @if($categories->count() > 1)
                <div class="dk-tabs" role="tablist">
                    @foreach($categories as $i => $category)
                        <button type="button" role="tab" data-tab="{{ $category->id }}" aria-selected="{{ $i === 0 ? 'true' : 'false' }}" @class(['on' => $i === 0]) style="--tone: {{ $tones[$i % count($tones)] }}">{{ $category->localized('name') }}<span>{{ $category->products->count() }}</span></button>
                    @endforeach
                </div>
            @endif
        </header>
        @forelse($categories as $i => $category)
            <div class="dk-shelf" data-shelf="{{ $category->id }}" style="--tone: {{ $tones[$i % count($tones)] }}" @if($i > 0) hidden @endif>
                @foreach($category->products as $product)
                    <article class="dk-card" data-product="{{ $product->id }}">
                        <div class="dk-card-shot">@if($product->main_image)<img src="{{ $media($product->main_image) }}" alt="{{ $product->localized('name') }}" loading="lazy">@else<span>{{ mb_substr($product->localized('name'), 0, 1) }}</span>@endif</div>
                        <div class="dk-card-body">
                            <h3>{{ $product->localized('name') }}</h3>
                            @if(filled($product->localized('description')))<p>{{ $product->localized('description') }}</p>@endif
                            @if($seesPrices && ! empty($units[$product->id]))
                                <ul class="dk-units">
                                    @foreach($units[$product->id] as $unit)
                                        <li>
                                            <span class="dk-unit-name">{{ $t['unit'][$unit['key']] }}</span>
                                            <strong>{{ $money($unit['price']) }} <small>₪</small></strong>
                                            @if($canOrder)
                                                <span class="dk-step" data-step data-unit="{{ $unit['key'] }}" data-price="{{ $unit['price'] }}">
                                                    <button type="button" data-less aria-label="−">−</button><output>0</output><button type="button" data-more aria-label="+">+</button>
                                                </span>
                                            @endif
                                        </li>
                                    @endforeach
                                </ul>
                            @else
                                @if(! empty($units[$product->id]))<p class="dk-soldby">{{ $t['soldBy'] }} {{ collect($units[$product->id])->map(fn ($u) => $t['unit'][$u['key']])->implode(' · ') }}</p>@endif
                                <a class="dk-lock" href="{{ route('merchant.login', ['redirect' => $here]) }}"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="5" y="11" width="14" height="9" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg>{{ $t['locked'] }}</a>
                            @endif
                        </div>
                    </article>
                @endforeach
            </div>
        @empty
            <p class="dk-none">{{ $t['none'] }}</p>
        @endforelse
    </section>

    <section class="dk-how" id="dkHow">
        <h2>{{ $t['how'] }}</h2>
        <ol>@foreach($t['steps'] as $n => $step)<li><b>{{ $n + 1 }}</b><h3>{{ $step[0] }}</h3><p>{{ $step[1] }}</p></li>@endforeach</ol>
        @unless($merchant || $preview)<a class="dk-btn" href="{{ route('merchant.register', ['redirect' => $here]) }}">{{ $t['register'] }}</a>@endunless
    </section>

    @if($network->isNotEmpty())
        <section class="dk-network" id="dkNetwork">
            <header class="dk-head">
                <div><h2>{{ $t['network'] }}</h2><p>{{ $t['networkLead'] }}</p></div>
                <button class="dk-btn dk-ghost dk-small" type="button" id="dkNear" hidden>{{ $t['near'] }}</button>
            </header>
            <div class="dk-people" id="dkPeople">
                @foreach($network as $one)
                    @php $row = $one['row']; $phone = $digits($row->phone); $chat = $wa($row->whatsapp ?: $row->phone); $hasPlace = is_numeric($row->latitude) && is_numeric($row->longitude); @endphp
                    <article class="dk-person" @if($hasPlace) data-lat="{{ $row->latitude }}" data-lng="{{ $row->longitude }}" @endif>
                        <span class="dk-face">@if($row->image)<img src="{{ $media($row->image) }}" alt="" loading="lazy">@else{{ mb_substr($row->name, 0, 1) }}@endif</span>
                        <div class="dk-person-words">
                            <small>{{ $t[$one['kind']] }}</small>
                            <h3>{{ $row->name }}</h3>
                            @if(filled($row->address))<p>{{ $row->address }}</p>@endif
                            <em data-far hidden></em>
                        </div>
                        <div class="dk-person-acts">
                            @if($phone !== '')<a href="tel:{{ $phone }}" aria-label="{{ $t['call'] }} {{ $row->name }}">{{ $t['call'] }}</a>@endif
                            @if($chat)<a class="wa" href="{{ $chat }}" target="_blank" rel="noopener" aria-label="{{ $t['wa'] }} {{ $row->name }}">{{ $t['wa'] }}</a>@endif
                            @if($hasPlace)<a href="https://www.google.com/maps/search/?api=1&query={{ $row->latitude }},{{ $row->longitude }}" target="_blank" rel="noopener">{{ $t['map'] }}</a>@endif
                        </div>
                    </article>
                @endforeach
            </div>
        </section>
    @endif
</main>

<footer class="dk-foot"><strong>{{ $shop->name }}</strong><a href="{{ route('home') }}">Ozman</a></footer>

@if($canOrder)
    {{-- The running order: a bar at the foot, and a sheet to review before sending. --}}
    <div class="dk-orderbar" id="dkBar" hidden>
        <div><b id="dkBarCount">0</b> {{ $t['items'] }} · {{ $t['total'] }} <b id="dkBarTotal">0</b> ₪</div>
        <button class="dk-btn" type="button" id="dkReview">{{ $t['review'] }}</button>
    </div>
    <div class="dk-layer" id="dkSheet" hidden>
        <section class="dk-sheet" role="dialog" aria-modal="true" aria-labelledby="dkSheetTitle">
            <button class="dk-close" type="button" data-close aria-label="{{ $t['close'] }}">×</button>
            <div id="dkSheetOrder">
                <h2 id="dkSheetTitle">{{ $t['basket'] }}</h2>
                <p class="dk-sheet-to">{{ $t['to'] }} <b>{{ $merchantDistributor->name }}</b></p>
                <ul class="dk-lines" id="dkLines"></ul>
                <p class="dk-sum"><span>{{ $t['total'] }}</span><strong><b id="dkSheetTotal">0</b> ₪</strong></p>
                <p class="dk-error" id="dkError" role="alert" hidden></p>
                <button class="dk-btn dk-wide" type="button" id="dkSend">{{ $t['send'] }}</button>
            </div>
            <div id="dkSheetDone" hidden>
                <span class="dk-tick" aria-hidden="true">✓</span>
                <h2>{{ $t['done'] }}</h2>
                <p class="dk-done-number">{{ $t['number'] }} <b id="dkOrderNumber"></b></p>
                <p>{{ $t['doneLead'] }}</p>
                <button class="dk-btn dk-ghost dk-wide" type="button" data-close>{{ $t['again'] }}</button>
            </div>
        </section>
    </div>
@endif

<script type="application/json" id="dkData">{!! json_encode([
    'canOrder' => (bool) $canOrder,
    'quote' => route('ozman.drinks.quote'),
    'order' => route('front-orders.store'),
    'names' => $products->mapWithKeys(fn ($p) => [$p->id => $p->localized('name')]),
    't' => ['unit' => $t['unit'], 'sending' => $t['sending'], 'send' => $t['send'], 'failed' => $t['failed'], 'empty' => $t['empty'], 'km' => $t['km']],
], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
<script src="{{ asset($js).'?v='.filemtime(public_path($js)) }}" defer></script>
</body>
</html>
