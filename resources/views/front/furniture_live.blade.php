{{--
    The room designer inside the camera (a trial): the shop's 3D pieces are placed in the customer's real room, several
    at once, each dragged with a finger, turned with two, recoloured, removed; the total follows and all are ordered
    together. The camera tracking is the 8th Wall XR Engine (free binary, Niantic Spatial's XR Engine License), which
    runs in the page on both iPhone and Android. Needs $shop and $products (pieces with a 3D model).
--}}
@php
    $locale = app()->getLocale();
    $t = match ($locale) {
        'he' => ['title' => 'עצבו בחדר האמיתי', 'lead' => 'המצלמה נפתחת על החדר שלכם. בחרו פריטים, גררו אותם למקומם, והחליפו צבעים, הכול בתוך המצלמה.', 'start' => 'פתחו את המצלמה', 'back' => 'חזרה לחנות', 'aim' => 'כוונו את המצלמה לרצפה והזיזו מעט את הטלפון', 'pickPiece' => 'בחרו פריט מלמטה כדי להציב אותו על העיגול', 'help' => 'אצבע אחת: גרירה · שתי אצבעות: סיבוב', 'pieces' => 'פריטים', 'order' => 'הזמינו הכול', 'remove' => 'הסרה', 'total' => 'סה״כ', 'name' => 'השם שלך', 'phone' => 'טלפון או ווטסאפ', 'send' => 'שלחו הזמנה בווטסאפ', 'need' => 'כתבו שם וטלפון קודם.', 'close' => 'סגירה', 'loading' => 'טוען את הפריט…', 'noFloor' => 'עוד לא מצאנו את הרצפה. הזיזו מעט את הטלפון.', 'colour' => 'צבע', 'trial' => 'גרסת ניסיון', 'cameraOff' => 'המצלמה לא אושרה. אשרו את המצלמה לאתר בהגדרות הדפדפן ורעננו את הדף.', 'sensorsOff' => 'חיישני התנועה לא אושרו. באייפון: הגדרות ← Safari ← תנועה והתמצאות, ואז רעננו את הדף ואשרו.', 'sensorsDead' => 'הדפדפן הזה לא נותן גישה לחיישני התנועה של הטלפון. פתחו את הדף ב־Chrome (אנדרואיד) או ב־Safari (אייפון).', 'noPieces' => 'לחנות הזו עדיין אין פריטים בתלת־ממד.'],
        'en' => ['title' => 'Design in your real room', 'lead' => 'The camera opens on your room. Pick pieces, drag them into place and change colours, all inside the camera.', 'start' => 'Open the camera', 'back' => 'Back to the shop', 'aim' => 'Point the camera at the floor and move the phone a little', 'pickPiece' => 'Pick a piece below to place it on the circle', 'help' => 'One finger: drag · two fingers: turn', 'pieces' => 'pieces', 'order' => 'Order all', 'remove' => 'Remove', 'total' => 'Total', 'name' => 'Your name', 'phone' => 'Phone or WhatsApp', 'send' => 'Send the order on WhatsApp', 'need' => 'Write your name and phone first.', 'close' => 'Close', 'loading' => 'Loading the piece…', 'noFloor' => 'The floor is not found yet. Move the phone a little.', 'colour' => 'Colour', 'trial' => 'Trial version', 'cameraOff' => 'The camera was not allowed. Allow the camera for this site in the browser\'s settings and reload the page.', 'sensorsOff' => 'The motion sensors were not allowed. On iPhone: Settings → Safari → Motion & Orientation Access, then reload the page and allow.', 'sensorsDead' => 'This browser does not give the page the phone\'s motion sensors. Open the page in Chrome (Android) or Safari (iPhone).', 'noPieces' => 'This shop has no 3D pieces yet.'],
        default => ['title' => 'صمّم بغرفتك الحقيقية', 'lead' => 'الكاميرا بتفتح على غرفتك. اختار القطع، اسحبها لمكانها، وغيّر ألوانها، كله جوا الكاميرا.', 'start' => 'افتح الكاميرا', 'back' => 'ارجع للمحل', 'aim' => 'وجّه الكاميرا عالأرض وحرّك التلفون شوي', 'pickPiece' => 'اختار قطعة من تحت لتنحط عالدائرة', 'help' => 'إصبع واحد: اسحب · إصبعين: لفّ', 'pieces' => 'قطع', 'order' => 'اطلب الكل', 'remove' => 'شيلها', 'total' => 'المجموع', 'name' => 'اسمك', 'phone' => 'رقم الجوال أو واتساب', 'send' => 'ابعت الطلب عالواتساب', 'need' => 'اكتب الاسم ورقم الجوال أول.', 'close' => 'إغلاق', 'loading' => 'عم نجيب القطعة…', 'noFloor' => 'لسا ما لقينا الأرض. حرّك التلفون شوي.', 'colour' => 'اللون', 'trial' => 'نسخة تجريبية', 'cameraOff' => 'ما انسمح للكاميرا. اسمح للكاميرا لهالموقع من إعدادات المتصفح وحدّث الصفحة.', 'sensorsOff' => 'ما انسمح لحساسات الحركة. عالآيفون: الإعدادات ← Safari ← الحركة والاتجاه، وبعدها حدّث الصفحة ووافق.', 'sensorsDead' => 'هالمتصفح ما بيعطي الصفحة حساسات الحركة تاعت التلفون. افتح الصفحة بـ Chrome (أندرويد) أو Safari (آيفون).', 'noPieces' => 'هالمحل لسا ما عنده قطع مجسّمة.'],
    };
    $media = fn ($path) => filled($path) ? (\Illuminate\Support\Str::startsWith($path, ['http://', 'https://', 'storage/']) ? asset($path) : asset('storage/'.$path)) : null;
    $pieces = $products->map(function ($p) use ($media) {
        $attrs = (array) $p->catalog_attributes;

        return [
            'id' => $p->id, 'name' => $p->localized('name'), 'price' => (float) ($p->discount_price ?: $p->price),
            'image' => $media($p->main_image), 'model' => asset('storage/'.$p->model_3d), 'size' => array_filter((array) $p->model_3d_size) ?: null,
            'colours' => array_values(array_filter((array) ($attrs['model_colors'] ?? []), fn ($c) => is_array($c) && filled($c['variant'] ?? null))),
        ];
    })->values();
    $look = \App\Support\ShopTemplates::look($shop, $locale);
    $accent = $look['accent'] ?? config('shop_templates.furniture_appliances.showroom.accent');
    // The engine comes from the npm CDN at a fixed version: in its original form, as its licence asks.
    $engine = 'https://cdn.jsdelivr.net/npm/@8thwall/engine-binary@1.0.0/dist/xr.js';
@endphp
<!doctype html>
<html lang="{{ $locale }}" dir="{{ $locale === 'en' ? 'ltr' : 'rtl' }}">
<head>
    <meta charset="utf-8">
    <meta name="color-scheme" content="light only">
    <meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover,user-scalable=no">
    <meta name="robots" content="noindex">
    <title>{{ $t['title'] }} · {{ $shop->name }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('planner/planner.css').'?v='.filemtime(public_path('planner/planner.css')) }}">
    <link rel="stylesheet" href="{{ asset('planner/live.css').'?v='.filemtime(public_path('planner/live.css')) }}">
    <script type="importmap">{"imports": {"three": "{{ asset('vendor/three/three.module.min.js') }}", "three/addons/": "{{ asset('vendor/three/addons') }}/"}}</script>
    @include('front.partials.catalog_checkout')
</head>
<body class="pl lv" style="--pl-accent: {{ $accent }}; --pl-on-accent: {{ $look['on_accent'] ?? '#fbf6ec' }};">
<canvas id="lvCanvas"></canvas>

<header class="pl-bar">
    <a class="pl-back" href="{{ $shop->publicUrl() }}" aria-label="{{ $t['back'] }}">@if($locale === 'en')←@else→@endif<span>{{ $shop->name }}</span></a>
    <span class="lv-state" id="lvState">{{ $t['trial'] }}</span>
</header>
<p class="pl-hint off" id="lvHint"></p>
<p class="pl-toast" id="plToast" role="status" aria-live="polite"></p>

<div class="pl-tools" id="lvTools" hidden>
    <strong id="lvToolsName"></strong>
    <div class="pl-swatches" id="lvColours" role="group" aria-label="{{ $t['colour'] }}"></div>
    <div class="pl-acts"><button type="button" id="lvRemove" class="pl-danger">{{ $t['remove'] }}</button></div>
</div>

<footer class="pl-dock" id="lvDock" hidden>
    <div class="pl-tray" id="lvTray" role="list">
        @forelse($pieces as $piece)
            <button type="button" class="pl-piece" data-piece="{{ $piece['id'] }}" role="listitem">
                @if($piece['image'])<img src="{{ $piece['image'] }}" alt="">@else<span aria-hidden="true">{{ mb_substr($piece['name'], 0, 1) }}</span>@endif
                <b>{{ $piece['name'] }}</b>
                <small>{{ rtrim(rtrim(number_format($piece['price'], 2), '0'), '.') }} ₪</small>
            </button>
        @empty
            <p class="pl-none">{{ $t['noPieces'] }}</p>
        @endforelse
    </div>
    <div class="pl-sum">
        <p><span id="lvCount">0</span> {{ $t['pieces'] }} · <b id="lvTotal">0 ₪</b></p>
        <button type="button" class="pl-btn" id="lvOrder" disabled>{{ $t['order'] }}</button>
    </div>
</footer>

<div class="pl-layer" id="lvIntro">
    <div class="pl-card">
        <h1>{{ $t['title'] }}</h1>
        <p>{{ $t['lead'] }}</p>
        <p class="lv-why" id="lvWhy" role="alert" hidden></p>
        <button type="button" class="pl-btn" id="lvStart">{{ $t['start'] }}</button>
        <a class="pl-link lv-plain" href="{{ route('furniture.planner', $shop) }}">{{ $t['back'] }}</a>
        <small class="lv-credit">AR: 8th Wall XR Engine © Niantic Spatial, Inc. · <a href="https://github.com/8thwall/engine/blob/main/LICENSE" rel="noopener" target="_blank">XR Engine License</a> · provided "as is", without warranties.</small>
    </div>
</div>

<div class="pl-layer" id="lvSheet" hidden>
    <section class="pl-card" role="dialog" aria-modal="true">
        <button type="button" class="pl-x" data-close aria-label="{{ $t['close'] }}">×</button>
        <h2>{{ $t['order'] }}</h2>
        <div class="pl-lines" id="lvLines"></div>
        <p class="pl-total"><span>{{ $t['total'] }}</span><b id="lvSheetTotal">0 ₪</b></p>
        <div class="pl-fields pl-fields-col"><input id="customerName" autocomplete="name" placeholder="{{ $t['name'] }}"><input id="customerPhone" inputmode="tel" autocomplete="tel" placeholder="{{ $t['phone'] }}"></div>
        <button type="button" class="pl-btn" id="sendOrder">{{ $t['send'] }}</button>
    </section>
</div>

<script type="application/json" id="lvData">{!! json_encode([
    'pieces' => $pieces->keyBy('id'), 'engine' => $engine,
    'extras' => 'https://cdn.jsdelivr.net/npm/@8thwall/xrextras@1/dist/xrextras.js',
    'coaching' => 'https://cdn.jsdelivr.net/npm/@8thwall/coaching-overlay@1/dist/coaching-overlay.js',
    't' => collect($t)->only(['aim', 'pickPiece', 'help', 'loading', 'noFloor', 'need', 'sensorsOff', 'sensorsDead', 'cameraOff']),
], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES) !!}</script>
<script type="module" src="{{ asset('planner/live.js').'?v='.filemtime(public_path('planner/live.js')) }}"></script>
</body>
</html>
