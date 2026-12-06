<!doctype html>
<html lang="{{ $lang }}" dir="{{ $lang === 'en' ? 'ltr' : 'rtl' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1,maximum-scale=1,user-scalable=no">
    <meta name="robots" content="noindex">
    <title>{{ $name }}</title>
    <style>
        html, body { margin: 0; height: 100%; background: transparent; color: #f4f7fb; font-family: system-ui, -apple-system, "Segoe UI", Tahoma, sans-serif; -webkit-tap-highlight-color: transparent; overflow: hidden; }
        #meal { position: absolute; inset: 0; }
        .build #meal { padding: 6px 10px 10px; box-sizing: border-box; }
        .ozm-chip { color: #f4f7fb; }
    </style>
</head>
<body class="{{ $thumb ? 'thumb' : 'build' }}">
<div id="meal" aria-label="{{ $name }}"></div>
<script type="module" src="{{ asset('meal-builder.js').'?v='.filemtime(public_path('meal-builder.js')) }}"></script>
<script>
(() => {
    const meal = @json($meal), labels = @json($labels), removed = @json($removed), thumb = @json($thumb);
    const tell = (names) => { try { window.OzmanApp?.postMessage(JSON.stringify(names)); } catch (e) {} };
    const start = () => {
        const el = document.getElementById('meal');
        if (thumb) { window.OzmanMeal.thumb(el, {kind: 'meal', shape: meal.shape, parts: meal.parts, removed}); return; }
        // The app sets what is taken out when its own boxes change; the page tells the app when a part is tapped.
        const view = window.OzmanMeal.mount(el, {shape: meal.shape, parts: meal.parts, removed, labels, height: Math.max(180, innerHeight - 96), onChange: tell});
        window.setRemoved = (names) => view.setRemoved(Array.isArray(names) ? names : []);
    };
    window.OzmanMeal ? start() : window.addEventListener('ozmeal:ready', start, {once: true});
})();
</script>
</body>
</html>
