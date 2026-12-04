{{-- A shop as a room you walk into: its sections along a hall, products on the walls, Fulla to take you to one. --}}
<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>{{ __('تجوّل في :shop', ['shop' => $shop->name]) }}</title>
    <meta name="description" content="{{ __('ادخل :shop وتمشّى بين الرفوف وشوف المنتجات بأسعارها.', ['shop' => $shop->name]) }}">
    <link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@600;800;900&display=swap" rel="stylesheet">
    @viewStyle('front.shop_room')
    {{-- three.js 0.160.0 (MIT), kept on the site itself. --}}
    <script type="importmap">{"imports": {"three": "{{ asset('vendor/three/three.module.min.js') }}", "three/addons/": "{{ asset('vendor/three/addons') }}/"}}</script>
</head>
<body data-theme="{{ $shop->catalog_type }}">
<canvas id="room" aria-label="{{ __('غرفة المحل ثلاثية الأبعاد') }}"></canvas>

<header class="room-top">
    <a class="room-back" href="{{ $shop->publicUrl() }}">← {{ __('رجوع للمحل') }}</a>
    <b class="room-name">{{ $shop->name }}</b>
</header>
<p class="room-hint" id="roomHint">{{ __('اسحب لتتلفّت · اكبس عالأرض لتمشي · اكبس على منتج لتشوفه') }}</p>
<div class="room-welcome" id="roomWelcome" aria-hidden="true"><small>{{ __('أهلاً فيك في') }}</small><b>{{ $shop->name }}</b><span>{{ $welcome }}</span></div>
<div class="room-loading" id="roomLoading" role="status">{{ __('عم نجهّز المحل…') }}</div>

<nav class="room-sections" id="roomSections" aria-label="{{ __('أقسام المحل') }}"></nav>

<aside class="room-card" id="roomCard" hidden aria-live="polite">
    <button type="button" class="room-card-x" id="roomCardX" aria-label="{{ __('سكّر') }}">×</button>
    <img id="roomCardImg" alt="">
    <div class="room-card-info">
        <small id="roomCardSection"></small>
        <b id="roomCardName"></b>
        <span class="room-card-price" id="roomCardPrice"></span>
        <div class="room-card-act">
            <button type="button" id="roomCardAdd">{{ __('أضف لسلة فُلّة') }}</button>
            <a id="roomCardOpen" href="#">{{ __('صفحة المنتج') }}</a>
            <button type="button" id="roomCard3dBtn" dir="auto" hidden>{{ __('شوفه 3D') }}</button>
        </div>
        <p class="room-card-msg" id="roomCardMsg" role="status"></p>
    </div>
    <div class="room-card-3d" id="roomCard3d" hidden></div>
</aside>

<div class="room-empty" id="roomEmpty" hidden>{{ __('لسا ما في منتجات معروضة بهالمحل.') }} <a href="{{ $shop->publicUrl() }}">{{ __('ارجع للمحل') }}</a></div>
<noscript><p class="room-empty">{{ __('الغرفة بتحتاج جافاسكربت.') }}</p></noscript>

<script type="application/json" id="roomData">@json($room)</script>
<script type="application/json" id="roomText">@json($text)</script>
<script>window.OzmanModelViewer = @json($modelViewer);</script>
<script type="module" src="{{ asset('shop-room.js') }}?v={{ @filemtime(public_path('shop-room.js')) }}"></script>
@include('front.partials.shopping_assistant')
</body>
</html>
