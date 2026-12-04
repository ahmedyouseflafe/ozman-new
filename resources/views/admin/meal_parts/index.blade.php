<!doctype html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
    <title>{{ __('مكونات الوجبات') }} | {{ $shop->name }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700;800;900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@tabler/icons-webfont@2.47.0/tabler-icons.min.css">
    @viewStyle('admin.meal_parts.index')
</head>
<body>
@include('admin.includes.sidebar')
<main class="meal-page">
    <section class="hero">
        <div>
            <span class="eyebrow">{{ __('الوجبات بالـ3D') }}</span>
            <h1>{{ __('شو جوّا كل وجبة') }}</h1>
            <p>{{ __('فُلّة بتقترح مكونات كل وجبة. إنت بتراجعها وبتأكدها، وبعدها الزبون بيشوف الوجبة بالـ3D وبيشيل اللي ما بده إياه (زي البصل)، والطلب بيوصلك مكتوب فيه «بدون …».') }}</p>
        </div>
        <div class="hero-actions">
            @if($counts['waiting'])
            <form method="post" action="{{ route('meal-parts.suggest', $shop) }}">@csrf
                <button class="btn primary" type="submit"><i class="ti ti-sparkles"></i> {{ __('خلّي فُلّة تفصّل :n وجبة', ['n' => $counts['waiting']]) }}</button>
            </form>
            @endif
            @if($counts['suggested'])
            <form method="post" action="{{ route('meal-parts.confirm-all', $shop) }}">@csrf
                <button class="btn" type="submit"><i class="ti ti-checks"></i> {{ __('أكّد كل الاقتراحات') }}</button>
            </form>
            @endif
        </div>
    </section>

    @if(session('status'))<div class="flash ok"><i class="ti ti-check"></i> {{ session('status') }}</div>@endif
    @if($errors->any())<div class="flash bad"><i class="ti ti-alert-circle"></i> {{ $errors->first() }}</div>@endif

    <nav class="tabs" aria-label="{{ __('الوجبات') }}">
        @foreach(['suggested' => __('بتستنى تأكيدك'), 'confirmed' => __('مأكّدة'), 'none' => __('بدون مكونات')] as $key => $label)
            <a href="{{ route('meal-parts.index', [$shop, 'tab' => $key]) }}" class="{{ $tab === $key ? 'on' : '' }}" @if($tab === $key) aria-current="page" @endif>{{ $label }} <b>{{ $counts[$key] }}</b></a>
        @endforeach
    </nav>

    @forelse($meals as $meal)
        @php
            $attributes = $meal->catalog_attributes ?? [];
            $parts = \App\Services\Products\MealParts::clean((array) ($attributes['meal_parts'] ?? []));
            $shape = $attributes['meal_shape'] ?? 'plate';
            $image = \App\Http\Controllers\Api\V1\Presenter::media($meal->images->first()?->image);
        @endphp
        <article class="meal" data-meal>
            <form method="post" action="{{ route('meal-parts.update', [$shop, $meal]) }}" class="meal-form">@csrf @method('PUT')
                <header>
                    @if($image)<img src="{{ $image }}" alt="" loading="lazy">@else<span class="ph"><i class="ti ti-tools-kitchen-2"></i></span>@endif
                    <div><h2>{{ $meal->name }}</h2><small>{{ number_format((float) ($meal->discount_price ?: $meal->price), 2) }} ₪</small></div>
                    <label class="shape">{{ __('شكلها') }}
                        <select name="shape" data-shape>
                            @foreach($shapes as $value => $label)<option value="{{ $value }}" @selected($shape === $value)>{{ $label }}</option>@endforeach
                        </select>
                    </label>
                </header>
                <div class="body">
                    <div class="preview">
                        <div class="stage" data-stage></div>
                        <button type="button" class="btn ghost small" data-preview><i class="ti ti-3d-cube-sphere"></i> {{ __('شوفها بالـ3D') }}</button>
                    </div>
                    <div class="parts">
                        <p class="hint">{{ __('من فوق لتحت. علّم «بينشال» على اللي الزبون بيقدر يشيله.') }}</p>
                        <ol data-rows>
                            @foreach($parts ?: [['name' => '', 'layer' => 'other', 'removable' => true]] as $i => $part)
                            <li class="row" data-row>
                                <input dir="auto" name="parts[{{ $i }}][name]" value="{{ $part['name'] }}" maxlength="60" placeholder="{{ __('اسم المكوّن') }}" aria-label="{{ __('اسم المكوّن') }}">
                                <select name="parts[{{ $i }}][layer]" aria-label="{{ __('شو هو') }}">
                                    @foreach($layers as $value => $label)<option value="{{ $value }}" @selected($part['layer'] === $value)>{{ $label }}</option>@endforeach
                                </select>
                                <label class="rm"><input type="hidden" name="parts[{{ $i }}][removable]" value="0"><input type="checkbox" name="parts[{{ $i }}][removable]" value="1" @checked($part['removable'])> {{ __('بينشال') }}</label>
                                <span class="move">
                                    <button type="button" class="icon" data-up aria-label="{{ __('لفوق') }}"><i class="ti ti-chevron-up"></i></button>
                                    <button type="button" class="icon" data-down aria-label="{{ __('لتحت') }}"><i class="ti ti-chevron-down"></i></button>
                                    <button type="button" class="icon bad" data-del aria-label="{{ __('امسح') }}"><i class="ti ti-x"></i></button>
                                </span>
                            </li>
                            @endforeach
                        </ol>
                        <button type="button" class="btn ghost small" data-add><i class="ti ti-plus"></i> {{ __('ضيف مكوّن') }}</button>
                    </div>
                </div>
                <footer>
                    <button class="btn primary" name="action" value="confirm"><i class="ti ti-check"></i> {{ $tab === 'confirmed' ? __('احفظ') : __('أكّد') }}</button>
                    <button class="btn ghost" name="action" value="none" formnovalidate><i class="ti ti-ban"></i> {{ __('مش وجبة (ما في مكونات)') }}</button>
                </footer>
            </form>
        </article>
    @empty
        <section class="panel"><p class="empty">
            @if($tab === 'suggested')
                {{ $counts['waiting'] ? __('اكبس «خلّي فُلّة تفصّل» فوق، وهي بتقترح مكونات وجباتك.') : __('ما في إشي بيستنى تأكيدك 👌') }}
            @elseif($tab === 'confirmed'){{ __('لسا ما أكّدت ولا وجبة.') }}
            @else{{ __('ما في أصناف بدون مكونات.') }}@endif
        </p></section>
    @endforelse
</main>
<script type="module" src="{{ asset('meal-builder.js').'?v='.filemtime(public_path('meal-builder.js')) }}"></script>
<script>
(() => {
    const labels = {without: @json(__('بدون')), back: @json(__('رجّعت')), core: @json(__('هاد أساسي بالوجبة')), hint: @json(__('هيك بيشوفها الزبون'))};
    let shown = null;
    const read = (card) => ({
        shape: card.querySelector('[data-shape]').value,
        parts: [...card.querySelectorAll('[data-row]')].map((row) => ({name: row.querySelector('input[dir]').value.trim(), layer: row.querySelector('select').value,
            removable: row.querySelector('input[type=checkbox]').checked})).filter((p) => p.name),
    });
    const preview = (card) => {
        const go = () => { shown?.view.destroy(); const stage = card.querySelector('[data-stage]'); shown = {card, view: window.OzmanMeal.mount(stage, {...read(card), height: 230, labels})}; };
        window.OzmanMeal ? go() : window.addEventListener('ozmeal:ready', go, {once: true});
    };
    const renumber = (list) => list.querySelectorAll('[data-row]').forEach((row, i) => row.querySelectorAll('[name]').forEach((f) => { f.name = f.name.replace(/parts\[\d+\]/, `parts[${i}]`); }));
    document.querySelectorAll('[data-meal]').forEach((card, index) => {
        const list = card.querySelector('[data-rows]');
        const changed = () => { renumber(list); if (shown?.card === card) preview(card); };
        card.querySelector('[data-preview]').addEventListener('click', () => preview(card));
        card.querySelector('[data-add]').addEventListener('click', () => {
            const row = list.querySelector('[data-row]').cloneNode(true);
            row.querySelector('input[dir]').value = ''; row.querySelector('select').value = 'other'; row.querySelector('input[type=checkbox]').checked = true;
            list.append(row); changed(); row.querySelector('input[dir]').focus();
        });
        list.addEventListener('click', (e) => {
            const row = e.target.closest('[data-row]'); if (!row) return;
            if (e.target.closest('[data-up]') && row.previousElementSibling) row.after(row.previousElementSibling);
            else if (e.target.closest('[data-down]') && row.nextElementSibling) row.before(row.nextElementSibling);
            else if (e.target.closest('[data-del]') && list.children.length > 1) row.remove();
            else return;
            changed();
        });
        card.addEventListener('change', () => { if (shown?.card === card) preview(card); });
        if (index === 0) preview(card);
    });
})();
</script>
</body>
</html>
