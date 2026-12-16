{{--
    The room planner of a furniture shop: a 3D room of the customer's own size. Pieces are dragged in from the tray,
    moved on the floor, turned, recoloured, removed; the total follows, and the whole room is ordered at once.
    Needs $shop and $products (the shop's pieces that have a 3D model).
--}}
@php
    $locale = app()->getLocale();
    $t = match ($locale) {
        'he' => ['title' => 'עצבו את החדר שלכם', 'back' => 'חזרה לחנות', 'roomSize' => 'מידות החדר', 'width' => 'רוחב', 'depth' => 'עומק', 'cm' => 'ס״מ', 'm' => 'מ׳', 'start' => 'התחילו לעצב', 'sizeLead' => 'כתבו את מידות החדר, ונבנה אותו בתלת־ממד.', 'hint' => 'בחרו פריט מלמטה · גררו אותו על הרצפה · גררו את הרקע כדי להסתובב', 'empty' => 'החדר ריק. בחרו פריט מהרצועה למטה.', 'total' => 'סה״כ', 'order' => 'הזמינו את החדר', 'pieces' => 'פריטים', 'turn' => 'סיבוב', 'copy' => 'שכפול', 'remove' => 'הסרה', 'top' => 'מבט מלמעלה', 'side' => 'מבט רגיל', 'clear' => 'ריקון החדר', 'name' => 'השם שלך', 'phone' => 'טלפון או ווטסאפ', 'send' => 'שלחו הזמנה בווטסאפ', 'need' => 'כתבו שם וטלפון קודם.', 'close' => 'סגירה', 'loading' => 'טוען את הפריט…', 'outside' => 'הפריט גדול מהחדר.', 'yourRoom' => 'החדר שלכם', 'noPieces' => 'לחנות הזו עדיין אין פריטים בתלת־ממד.', 'colour' => 'צבע', 'full' => 'אין מקום פנוי. הזיזו פריטים או הגדילו את החדר.'],
        'en' => ['title' => 'Design your room', 'back' => 'Back to the shop', 'roomSize' => 'Room size', 'width' => 'Width', 'depth' => 'Depth', 'cm' => 'cm', 'm' => 'm', 'start' => 'Start designing', 'sizeLead' => 'Write your room\'s size and we build it in 3D.', 'hint' => 'Pick a piece below · drag it on the floor · drag the background to look around', 'empty' => 'The room is empty. Pick a piece from the strip below.', 'total' => 'Total', 'order' => 'Order the room', 'pieces' => 'pieces', 'turn' => 'Turn', 'copy' => 'Copy', 'remove' => 'Remove', 'top' => 'From above', 'side' => 'Normal view', 'clear' => 'Empty the room', 'name' => 'Your name', 'phone' => 'Phone or WhatsApp', 'send' => 'Send the order on WhatsApp', 'need' => 'Write your name and phone first.', 'close' => 'Close', 'loading' => 'Loading the piece…', 'outside' => 'The piece is bigger than the room.', 'yourRoom' => 'Your room', 'noPieces' => 'This shop has no 3D pieces yet.', 'colour' => 'Colour', 'full' => 'No free place left. Move pieces or make the room bigger.'],
        default => ['title' => 'صمّم غرفتك', 'back' => 'ارجع للمحل', 'roomSize' => 'مقاس الغرفة', 'width' => 'العرض', 'depth' => 'العمق', 'cm' => 'سم', 'm' => 'م', 'start' => 'يلا نصمّم', 'sizeLead' => 'اكتب مقاس غرفتك، وبنبنيها قدامك ثلاثية الأبعاد.', 'hint' => 'اختار قطعة من تحت · اسحبها عالأرضية · اسحب الخلفية لتلف حوالين الغرفة', 'empty' => 'الغرفة فاضية. اختار قطعة من الشريط تحت.', 'total' => 'المجموع', 'order' => 'اطلب الغرفة', 'pieces' => 'قطع', 'turn' => 'لفّها', 'copy' => 'كمان وحدة', 'remove' => 'شيلها', 'top' => 'من فوق', 'side' => 'منظر عادي', 'clear' => 'فضّي الغرفة', 'name' => 'اسمك', 'phone' => 'رقم الجوال أو واتساب', 'send' => 'ابعت الطلب عالواتساب', 'need' => 'اكتب الاسم ورقم الجوال أول.', 'close' => 'إغلاق', 'loading' => 'عم نجيب القطعة…', 'outside' => 'القطعة أكبر من الغرفة.', 'yourRoom' => 'غرفتك', 'noPieces' => 'هالمحل لسا ما عنده قطع مجسّمة.', 'colour' => 'اللون', 'full' => 'ما ضل مكان فاضي. حرّك القطع أو كبّر الغرفة.'],
    };
    $media = fn ($path) => filled($path) ? (\Illuminate\Support\Str::startsWith($path, ['http://', 'https://', 'storage/']) ? asset($path) : asset('storage/'.$path)) : null;
    $pieces = $products->map(function ($p) use ($media) {
        $attrs = (array) $p->catalog_attributes;

        return [
            'id' => $p->id, 'name' => $p->localized('name'), 'price' => (float) ($p->discount_price ?: $p->price),
            'image' => $media($p->main_image), 'model' => asset('storage/'.$p->model_3d), 'size' => array_filter((array) $p->model_3d_size) ?: null,
            'colours' => array_values(array_filter((array) ($attrs['model_colors'] ?? []), fn ($c) => is_array($c) && filled($c['variant'] ?? null))),
            'section' => $p->category?->localized('name'),
        ];
    })->values();
    $look = \App\Support\ShopTemplates::look($shop, $locale);
    $accent = $look['accent'] ?? config('shop_templates.furniture_appliances.'.(\App\Support\ShopTemplates::active($shop) === 'home' ? 'home' : 'showroom').'.accent');
    $css = 'planner/planner.css';
    $js = 'planner/planner.js';
@endphp
<!doctype html>
<html lang="{{ $locale }}" dir="{{ $locale === 'en' ? 'ltr' : 'rtl' }}">
<head>
    <meta charset="utf-8">
    <meta name="color-scheme" content="light only">
    <meta name="theme-color" content="#ebe5db">
    <meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover,user-scalable=no">
    <title>{{ $t['title'] }} · {{ $shop->name }}</title>
    <meta name="description" content="{{ $t['sizeLead'] }}">
    <link rel="canonical" href="{{ route('furniture.planner', $shop) }}">
    <link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset($css).'?v='.filemtime(public_path($css)) }}">
    {{-- three.js 0.160.0 (MIT), kept on the site itself. --}}
    <script type="importmap">{"imports": {"three": "{{ asset('vendor/three/three.module.min.js') }}", "three/addons/": "{{ asset('vendor/three/addons') }}/"}}</script>
    @include('front.partials.catalog_checkout')
</head>
<body class="pl" style="--pl-accent: {{ $accent }}; --pl-on-accent: {{ $look['on_accent'] ?? '#fbf6ec' }};">
<canvas id="plCanvas" aria-label="{{ $t['yourRoom'] }}"></canvas>

<header class="pl-bar">
    <a class="pl-back" href="{{ $shop->publicUrl() }}" aria-label="{{ $t['back'] }}">@if($locale === 'en')←@else→@endif<span>{{ $shop->name }}</span></a>
    <div class="pl-views">
        <button type="button" id="plSize" aria-label="{{ $t['roomSize'] }}"><b id="plSizeText"></b></button>
        <a class="pl-live" href="{{ route('furniture.live', $shop) }}">{{ match ($locale) { 'he' => 'בחדר שלי', 'en' => 'In my room', default => 'بغرفتي' } }}</a>
        <button type="button" id="plTop" data-top="{{ $t['top'] }}" data-side="{{ $t['side'] }}">{{ $t['top'] }}</button>
    </div>
</header>

<p class="pl-hint" id="plHint">{{ $t['hint'] }}</p>
<p class="pl-toast" id="plToast" role="status" aria-live="polite"></p>

{{-- The piece in hand: turn it, recolour it, another one, take it out. --}}
<div class="pl-tools" id="plTools" hidden>
    <strong id="plToolsName"></strong>
    <div class="pl-swatches" id="plColours" role="group" aria-label="{{ $t['colour'] }}"></div>
    <div class="pl-acts">
        <button type="button" id="plTurnL" aria-label="{{ $t['turn'] }} ↺">↺</button>
        <button type="button" id="plTurnR" aria-label="{{ $t['turn'] }} ↻">↻</button>
        <button type="button" id="plCopy">{{ $t['copy'] }}</button>
        <button type="button" id="plRemove" class="pl-danger">{{ $t['remove'] }}</button>
    </div>
</div>

<footer class="pl-dock">
    <div class="pl-tray" id="plTray" role="list">
        @forelse($pieces as $piece)
            <button type="button" class="pl-piece" data-piece="{{ $piece['id'] }}" role="listitem">
                @if($piece['image'])<img src="{{ $piece['image'] }}" alt="" loading="lazy">@else<span aria-hidden="true">{{ mb_substr($piece['name'], 0, 1) }}</span>@endif
                <b>{{ $piece['name'] }}</b>
                <small>{{ rtrim(rtrim(number_format($piece['price'], 2), '0'), '.') }} ₪</small>
            </button>
        @empty
            <p class="pl-none">{{ $t['noPieces'] }}</p>
        @endforelse
    </div>
    <div class="pl-sum">
        <p><span id="plCount">0</span> {{ $t['pieces'] }} · <b id="plTotal">0 ₪</b></p>
        <button type="button" class="pl-btn" id="plOrder" disabled>{{ $t['order'] }}</button>
    </div>
</footer>

<div class="pl-layer" id="plSetup" hidden>
    <form class="pl-card" id="plSetupForm">
        <h1>{{ $t['title'] }}</h1>
        <p>{{ $t['sizeLead'] }}</p>
        <div class="pl-fields">
            <label>{{ $t['width'] }}<span><input id="plW" type="number" inputmode="numeric" min="150" max="1200" step="10" required><i>{{ $t['cm'] }}</i></span></label>
            <label>{{ $t['depth'] }}<span><input id="plD" type="number" inputmode="numeric" min="150" max="1200" step="10" required><i>{{ $t['cm'] }}</i></span></label>
        </div>
        <button type="submit" class="pl-btn">{{ $t['start'] }}</button>
        <button type="button" class="pl-link" id="plClear" hidden>{{ $t['clear'] }}</button>
    </form>
</div>

<div class="pl-layer" id="plSheet" hidden>
    <section class="pl-card" role="dialog" aria-modal="true" aria-labelledby="plSheetTitle">
        <button type="button" class="pl-x" data-close aria-label="{{ $t['close'] }}">×</button>
        <h2 id="plSheetTitle">{{ $t['order'] }}</h2>
        <div class="pl-lines" id="plLines"></div>
        <p class="pl-total"><span>{{ $t['total'] }}</span><b id="plSheetTotal">0 ₪</b></p>
        <div class="pl-fields pl-fields-col"><input id="customerName" autocomplete="name" placeholder="{{ $t['name'] }}"><input id="customerPhone" inputmode="tel" autocomplete="tel" placeholder="{{ $t['phone'] }}"></div>
        <button type="button" class="pl-btn" id="sendOrder">{{ $t['send'] }}</button>
    </section>
</div>

<script type="application/json" id="plData">{!! json_encode([
    'shop' => $shop->id, 'pieces' => $pieces->keyBy('id'),
    't' => collect($t)->only(['m', 'cm', 'empty', 'loading', 'outside', 'need', 'hint', 'full']),
], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
<script type="module" src="{{ asset($js).'?v='.filemtime(public_path($js)) }}"></script>
</body>
</html>
