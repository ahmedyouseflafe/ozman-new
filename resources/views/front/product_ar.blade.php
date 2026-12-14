<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">
<head>
    <meta charset="utf-8">
    {{-- This page is light by design: say so, so a phone browser's own "dark mode" does not repaint it dark. --}}
    <meta name="color-scheme" content="light only">
    <meta name="supported-color-schemes" content="light dark">
    <meta name="theme-color" content="#ebe5db">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;700;800&display=swap" rel="stylesheet">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>{{ __('شوفها بغرفتك') }} · {{ $product->localized('name') }}</title>
    <meta name="description" content="{{ __(':product من :shop، بالحجم الحقيقي بغرفتك.', ['product' => $product->localized('name'), 'shop' => $product->shop->name]) }}">
    @viewStyle('front.product_ar')
</head>
<body>
@php
    $price = (float) ($product->discount_price ?: $product->price);
    $sizeText = $size ? collect(['w' => __('عرض'), 'd' => __('عمق'), 'h' => __('ارتفاع')])
        ->filter(fn ($label, $key) => ! empty($size[$key]))->map(fn ($label, $key) => $label.' '.rtrim(rtrim(number_format($size[$key], 1, '.', ''), '0'), '.'))->implode(' × ').' '.__('سم') : null;
@endphp
<main class="wrap">
    <div class="top">
        <h1>{{ $product->localized('name') }}<small>{{ $product->shop->name }}</small></h1>
        <a class="back" href="{{ $product->shop->publicUrl() }}">{{ __('ارجع للمحل') }}</a>
    </div>
    <div class="stage">
        <model-viewer id="model" src="{{ $model }}" @if($product->main_image) poster="{{ asset(\Illuminate\Support\Str::startsWith($product->main_image, ['http', 'storage/']) ? $product->main_image : 'storage/'.$product->main_image) }}" @endif alt="{{ $product->localized('name') }}" ar ar-modes="webxr scene-viewer quick-look"
            ar-placement="floor" ar-scale="fixed" camera-controls touch-action="pan-y" camera-orbit="-35deg 74deg 105%" shadow-intensity="1.1" shadow-softness=".9" environment-image="neutral" exposure="1" interaction-prompt="auto">
            <button slot="ar-button" class="place" type="button">{{ __('📷 حطها بغرفتك') }}</button>
        </model-viewer>
    </div>
    <div class="facts">
        <span class="price">{{ number_format($price, 2) }} ₪</span>
        @if ($sizeText)<span class="size">{{ $sizeText }}</span>@endif
    </div>
    <div class="scan" id="scan" hidden>
        <div class="code">{!! preg_replace('/^<\?xml[^>]*>\s*/', '', (new \BaconQrCode\Writer(new \BaconQrCode\Renderer\ImageRenderer(new \BaconQrCode\Renderer\RendererStyle\RendererStyle(200, 1), new \BaconQrCode\Renderer\Image\SvgImageBackEnd)))->writeString(request()->fullUrl())) !!}</div>
        <div><b>{{ __('صوّر الكود بتلفونك') }}</b><span>{{ __('الكمبيوتر ما فيه كاميرا تمشي فيها بالغرفة. وجّه كاميرا التلفون عالكود، والقطعة بتطلع بغرفتك بحجمها الحقيقي.') }}</span></div>
    </div>
    <p class="note">{{ __('لفّ القطعة بإصبعك. على الجوال اكبس «حطها بغرفتك»، وجّه الكاميرا على الأرض، وبتطلع القطعة بحجمها الحقيقي.') }}</p>
</main>
<script type="module" src="{{ asset('vendor/model-viewer/model-viewer.min.js') }}"></script>
<script src="{{ asset('ar-pin.js').'?v='.filemtime(public_path('ar-pin.js')) }}" defer></script>
<script>
// Models made from a photo have no real size: scale them so the widest side matches the size the shop entered.
(() => {
    const size = @json($size);
    const viewer = document.getElementById('model');
    // No room view on this device (a computer): show the code to scan instead of a button that does nothing.
    viewer.addEventListener('load', () => { if (!viewer.canActivateAR) document.getElementById('scan').hidden = false; }, {once: true});
    // The colour the customer picked on the shop's page (?color=), when the model has it.
    const colour = new URLSearchParams(location.search).get('color');
    if (colour) viewer.addEventListener('load', () => { if ((viewer.availableVariants || []).includes(colour)) viewer.variantName = colour; }, {once: true});
    if (!size || !(size.w || size.d || size.h)) return;
    viewer.addEventListener('load', () => {
        const box = viewer.getDimensions(); // metres
        const wanted = [size.w, size.d, size.h].map((cm) => cm ? cm / 100 : null);
        const actual = [box.x, box.z, box.y];
        const ratios = wanted.map((w, i) => w && actual[i] > 0 ? w / actual[i] : null).filter(Boolean);
        if (!ratios.length) return;
        const scale = ratios.reduce((a, b) => a + b, 0) / ratios.length;
        if (Math.abs(scale - 1) > 0.02) viewer.scale = `${scale} ${scale} ${scale}`;
    }, {once: true});
})();
</script>
</body>
</html>
