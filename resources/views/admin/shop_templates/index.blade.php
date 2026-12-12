<!doctype html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
    <title>{{ __('شكل المحل') }} | {{ $shop->name }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700;800;900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@tabler/icons-webfont@2.47.0/tabler-icons.min.css">
    @viewStyle('admin.shop_templates.index')
</head>
<body>
@include('admin.includes.sidebar')
<main class="tpl-page">
    <section class="hero">
        <span class="eyebrow">{{ __('شكل المحل') }}</span>
        <h1>{{ __('اختار شكل صفحتك قدام الزباين') }}</h1>
        <p>{{ __('كل الأشكال بتعرض نفس منتجاتك وأسعارك، والطلبات بتوصلك زي ما هي. الفرق بس بطريقة العرض، وبتقدر تبدّل بأي وقت.') }}</p>
    </section>

    @if(session('status'))<div class="flash ok"><i class="ti ti-check"></i> {{ session('status') }}</div>@endif
    @if($errors->any())<div class="flash bad"><i class="ti ti-alert-circle"></i> {{ $errors->first() }}</div>@endif

    @if($templates === [])
        <section class="panel empty">{{ __('لسا ما في أشكال إضافية لنوع محلك. بنضيفها قريباً.') }}</section>
    @else
        <div class="tpl-grid">
            @foreach($templates as $key => $template)
                @php
                    $previewUrl = $shop->publicUrl().(str_contains($shop->publicUrl(), '?') ? '&' : '?').'template='.$key;
                    $shot = 'templates/'.$key.'/preview.jpg';
                @endphp
                <article @class(['tpl', 'on' => $current === $key])>
                    <a class="tpl-shot" href="{{ $previewUrl }}" target="_blank" rel="noopener" style="--ground: {{ $template['ground'] ?? '#0b1218' }}" aria-label="{{ __('عاين :name على محلك', ['name' => __($template['name'])]) }}">
                        @if(is_file(public_path($shot)))
                            <img src="{{ asset($shot).'?v='.filemtime(public_path($shot)) }}" alt="" loading="lazy">
                        @else
                            <span>{{ __($template['name']) }}</span>
                        @endif
                    </a>
                    <div class="tpl-body">
                        <h2>{{ __($template['name']) }} @if($current === $key)<em><i class="ti ti-check"></i> {{ __('المستخدم حالياً') }}</em>@endif</h2>
                        <p>{{ __($template['blurb']) }}</p>
                        <div class="tpl-actions">
                            <a class="btn" href="{{ $previewUrl }}" target="_blank" rel="noopener"><i class="ti ti-eye"></i> {{ __('عاينه على محلك') }}</a>
                            @if($current !== $key)
                                <form method="post" action="{{ route('shop-templates.update', $shop) }}">@csrf @method('PUT')
                                    <input type="hidden" name="template" value="{{ $key }}">
                                    <button class="btn primary" type="submit"><i class="ti ti-brush"></i> {{ __('استخدم هاد الشكل') }}</button>
                                </form>
                            @endif
                        </div>
                    </div>
                </article>
            @endforeach
        </div>
        <p class="hint">{{ __('المعاينة بتفتح صفحتك بالشكل الجديد بدون ما تغيّر إشي: الزباين بيضلوا يشوفوا الشكل الحالي لحد ما تكبس «استخدم هاد الشكل».') }}</p>
    @endif
</main>
</body>
</html>
