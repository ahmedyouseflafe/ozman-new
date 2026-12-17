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
                    // A look shared by several kinds of shop has a picture per kind (preview-furniture_appliances.jpg), else its own.
                    $shot = is_file(public_path('templates/'.$key.'/preview-'.$shop->catalog_type.'.jpg')) ? 'templates/'.$key.'/preview-'.$shop->catalog_type.'.jpg' : 'templates/'.$key.'/preview.jpg';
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
        @if($options !== [])
            @php
                $accentNow = $look['accent'] ?? ($templates[$current]['accent'] ?? '#1d1712');
                $picked = array_map('intval', (array) ($saved['featured'] ?? []));
                $max = (int) ($templates[$current]['showcase'] ?? 4);
                $swatches = ['#1d1712', '#b3402e', '#c8651b', '#b8860b', '#2f7d4f', '#1f6f78', '#27408b', '#6b3fa0', '#a8326b'];
            @endphp
            <form class="panel own" method="post" action="{{ route('shop-templates.options', $shop) }}" enctype="multipart/form-data">
                @csrf @method('PUT')
                <header>
                    <span class="eyebrow">{{ __('لمساتك على :name', ['name' => __($templates[$current]['name'])]) }}</span>
                    <h2>{{ __('خلّي الشكل شكلك') }}</h2>
                    <p>{{ __('كل خانة اختيارية. اللي بتتركه فاضي بنعبّيه إحنا من بيانات محلك.') }}</p>
                </header>

                @if(in_array('title', $options, true) || in_array('tagline', $options, true))
                    <fieldset>
                        <legend><i class="ti ti-typography"></i> {{ __('كلام الواجهة') }}</legend>
                        @if(in_array('title', $options, true))
                            <label>{{ __('العنوان الكبير') }}
                                <input type="text" name="title" maxlength="60" value="{{ old('title', $saved['title'] ?? '') }}" placeholder="{{ __('مثلاً: أطيب برغر بالبلد') }}">
                                <small>{{ __('جملة قصيرة، بتنكتب بخط كبير على سطرين بأول الصفحة.') }}</small>
                            </label>
                        @endif
                        @if(in_array('tagline', $options, true))
                            <label>{{ __('الجملة الترحيبية') }}
                                <textarea name="tagline" maxlength="180" rows="2" placeholder="{{ __('مثلاً: لحمة طازة كل يوم، وخبز من فرننا. بنوصّل لباب بيتك.') }}">{{ old('tagline', $saved['tagline'] ?? '') }}</textarea>
                                <small>{{ __('سطر أو سطرين تحت العنوان.') }}</small>
                            </label>
                        @endif
                        <details class="own-langs" @if(collect(['title_he', 'title_en', 'tagline_he', 'tagline_en'])->contains(fn ($k) => filled($saved[$k] ?? null))) open @endif>
                            <summary>{{ __('بالعبري والإنجليزي (اختياري)') }}</summary>
                            <p><small>{{ __('الزبون اللي بيفتح صفحتك بلغة ثانية بيشوف كلامك بلغته. إذا تركتها فاضية بيشوف نفس الكلام اللي فوق.') }}</small></p>
                            @foreach(['he' => 'עברית', 'en' => 'English'] as $code => $language)
                                <div class="own-lang" dir="{{ $code === 'en' ? 'ltr' : 'rtl' }}" lang="{{ $code }}">
                                    <b>{{ $language }}</b>
                                    @if(in_array('title', $options, true))<input type="text" name="title_{{ $code }}" maxlength="60" value="{{ old('title_'.$code, $saved['title_'.$code] ?? '') }}" aria-label="{{ __('العنوان الكبير') }} ({{ $language }})" placeholder="{{ $code === 'en' ? 'Big headline' : 'הכותרת הגדולה' }}">@endif
                                    @if(in_array('tagline', $options, true))<textarea name="tagline_{{ $code }}" maxlength="180" rows="2" aria-label="{{ __('الجملة الترحيبية') }} ({{ $language }})" placeholder="{{ $code === 'en' ? 'Welcome sentence' : 'משפט הפתיחה' }}">{{ old('tagline_'.$code, $saved['tagline_'.$code] ?? '') }}</textarea>@endif
                                </div>
                            @endforeach
                        </details>
                    </fieldset>
                @endif

                @if(in_array('hero', $options, true))
                    <fieldset>
                        <legend><i class="ti ti-photo-video"></i> {{ __('صورة أو فيديو الواجهة') }}</legend>
                        <div class="own-hero">
                            <div class="own-hero-now">
                                @if($look['hero'])
                                    @if($look['hero']['type'] === 'video')
                                        <video src="{{ $look['hero']['url'] }}" muted loop playsinline autoplay></video>
                                    @else
                                        <img src="{{ $look['hero']['url'] }}" alt="">
                                    @endif
                                @else
                                    <span><i class="ti ti-photo"></i>{{ __('ما في صورة: بنعرض صور وجباتك') }}</span>
                                @endif
                            </div>
                            <div class="own-hero-fields">
                                <label>{{ $look['hero'] ? __('بدّلها') : __('ارفع صورة أو فيديو') }}
                                    <input type="file" name="hero" accept="image/jpeg,image/png,image/webp,video/mp4,video/webm" data-own-hero data-max-mb="{{ $heroLimitMb }}" data-too-big="{{ __('الملف أكبر من :max ميغا. اختار ملف أصغر.', ['max' => $heroLimitMb]) }}">
                                    <small>{{ __('صورة لمحلك أو لأطيب صحن عندك، أو فيديو قصير بدون صوت. الطولي أحلى من العرضي. لحد :max ميغا.', ['max' => $heroLimitMb]) }}</small>
                                </label>
                                @if($look['hero'])
                                    <label class="check"><input type="checkbox" name="hero_remove" value="1"> {{ __('شيلها وارجع لصور الوجبات') }}</label>
                                @endif
                            </div>
                        </div>
                    </fieldset>
                @endif

                @if(in_array('film', $options, true) && $films !== [])
                    @php
                        $filmSaved = (string) ($saved['film']['key'] ?? '');
                        $filmNow = $filmSaved === 'none' ? 'none' : (isset($films[$filmSaved]) ? $filmSaved : array_key_first($films));
                    @endphp
                    <fieldset data-own-film>
                        <legend><i class="ti ti-movie"></i> {{ __('فيلم الافتتاح') }}</legend>
                        <small>{{ __('فيديو قصير بيملّي أول الصفحة والزبون بيمشّيه بإصبعه وهو نازل. هو افتتاحية بس: البيع بيبدأ من القطع اللي تحته.') }}</small>
                        <div class="own-films">
                            @foreach($films as $key => $film)
                                <label @class(['on' => $filmNow === $key])>
                                    <input type="radio" name="film_key" value="{{ $key }}" @checked($filmNow === $key)>
                                    <img src="{{ asset($film['poster']).'?v='.@filemtime(public_path($film['poster'])) }}" alt="" loading="lazy">
                                    <span><b>{{ __($film['name']) }}</b>{{ __($film['blurb']) }}</span>
                                </label>
                            @endforeach
                            <label @class(['none', 'on' => $filmNow === 'none'])>
                                <input type="radio" name="film_key" value="none" @checked($filmNow === 'none')>
                                <i class="ti ti-movie-off"></i>
                                <span><b>{{ __('بدون فيلم') }}</b>{{ $shop->catalog_type === 'furniture_appliances' && $current === 'showroom' ? __('القطع المجسّمة هي اللي بتفتح الصفحة.') : __('الصفحة بتفتح بعنوانك وجملتك الترحيبية.') }}</span>
                            </label>
                        </div>
                        @foreach($films as $key => $film)
                            @php $mine = (array) ($saved['film']['headlines'][$key] ?? []); @endphp
                            <div class="own-film-lines" data-film-lines="{{ $key }}" @if($filmNow !== $key) hidden @endif>
                                <b>{{ __('عناوين الفيلم') }}</b>
                                <small>{{ __('أربع عناوين بتطلع ورا بعض فوق الفيلم. اللي بتتركه فاضي بيضل عنوان الفيلم الأصلي (المكتوب بالرمادي).') }}</small>
                                @foreach($film['headlines'] as $i => $line)
                                    <div class="own-film-line">
                                        <em>{{ $i + 1 }}</em>
                                        <input type="text" maxlength="60" name="film_lines[{{ $i }}][ar]" value="{{ old('film_lines.'.$i.'.ar', $mine[$i]['ar'] ?? '') }}" placeholder="{{ str_replace('|', ' ', $line['ar']) }}" @disabled($filmNow !== $key)>
                                        <input type="text" maxlength="60" name="film_lines[{{ $i }}][he]" dir="rtl" lang="he" value="{{ old('film_lines.'.$i.'.he', $mine[$i]['he'] ?? '') }}" placeholder="{{ str_replace('|', ' ', $line['he']) }}" aria-label="עברית" @disabled($filmNow !== $key)>
                                        <input type="text" maxlength="60" name="film_lines[{{ $i }}][en]" dir="ltr" lang="en" value="{{ old('film_lines.'.$i.'.en', $mine[$i]['en'] ?? '') }}" placeholder="{{ str_replace('|', ' ', $line['en']) }}" aria-label="English" @disabled($filmNow !== $key)>
                                    </div>
                                @endforeach
                            </div>
                        @endforeach
                    </fieldset>
                @endif

                @if(in_array('accent', $options, true))
                    <fieldset>
                        <legend><i class="ti ti-palette"></i> {{ __('اللون الأساسي') }}</legend>
                        <div class="own-colors" data-own-colors>
                            @foreach($swatches as $swatch)
                                <button type="button" data-color="{{ $swatch }}" style="--c: {{ $swatch }}" @class(['on' => strtolower($accentNow) === $swatch]) aria-label="{{ $swatch }}"></button>
                            @endforeach
                            <label class="own-pick">{{ __('لون ثاني') }} <input type="color" name="accent" value="{{ old('accent', $accentNow) }}"></label>
                        </div>
                        <small>{{ __('لون الأزرار والعروض. خليه لون شعارك.') }}</small>
                    </fieldset>
                @endif

                @if(in_array('featured', $options, true) && $products->isNotEmpty())
                    <fieldset>
                        @if($shop->catalog_type === 'furniture_appliances')
                            <legend><i class="ti ti-star"></i> {{ __('قطع الواجهة') }}</legend>
                            <small>{{ __('اختار لحد :max قطع تاخد كل وحدة شاشة لحالها بأول الصفحة. بتنعرض القطع اللي إلها مجسّم 3D بس. إذا ما اخترت، بنختار إحنا.', ['max' => $max]) }}</small>
                        @else
                            <legend><i class="ti ti-star"></i> {{ __('وجبات الواجهة') }}</legend>
                        <small>{{ __('اختار لحد :max وجبات تاخد كل وحدة شاشة لحالها بأول الصفحة. إذا ما اخترت، بنختار إحنا اللي إلها صور.', ['max' => $max]) }}</small>
                        @endif
                        <div class="own-meals" data-own-meals data-max="{{ $max }}">
                            @foreach($products as $product)
                                <label @class(['on' => in_array($product->id, $picked, true)])>
                                    <input type="checkbox" name="featured[]" value="{{ $product->id }}" @checked(in_array($product->id, $picked, true))>
                                    @if($product->main_image)<img src="{{ asset($product->main_image) }}" alt="" loading="lazy">@else<i class="ti ti-photo-off"></i>@endif
                                    <span>{{ $product->name }}</span>
                                </label>
                            @endforeach
                        </div>
                    </fieldset>
                @endif

                <div class="own-actions">
                    <button class="btn primary" type="submit"><i class="ti ti-device-floppy"></i> {{ __('احفظ لمساتي') }}</button>
                    <a class="btn" href="{{ $shop->publicUrl() }}" target="_blank" rel="noopener"><i class="ti ti-external-link"></i> {{ __('شوف صفحتي') }}</a>
                </div>
            </form>
            <script>
                (() => {
                    const colors = document.querySelector('[data-own-colors]');
                    const input = colors?.querySelector('input[type=color]');
                    colors?.addEventListener('click', (event) => {
                        const button = event.target.closest('[data-color]');
                        if (!button) return;
                        input.value = button.dataset.color;
                        colors.querySelectorAll('[data-color]').forEach((b) => b.classList.toggle('on', b === button));
                    });
                    input?.addEventListener('input', () => colors.querySelectorAll('[data-color]').forEach((b) => b.classList.toggle('on', b.dataset.color === input.value)));
                    // A file over the limit is refused here, before a long upload that the server would throw away.
                    const hero = document.querySelector('[data-own-hero]');
                    hero?.addEventListener('change', () => {
                        const file = hero.files[0];
                        const tooBig = file && file.size > Number(hero.dataset.maxMb) * 1024 * 1024;
                        hero.setCustomValidity(tooBig ? hero.dataset.tooBig : '');
                        if (tooBig) hero.reportValidity();
                    });
                    // The headlines shown (and sent) are the picked film's.
                    const film = document.querySelector('[data-own-film]');
                    film?.addEventListener('change', (event) => {
                        if (event.target.name !== 'film_key') return;
                        film.querySelectorAll('.own-films label').forEach((label) => label.classList.toggle('on', label.querySelector('input').checked));
                        film.querySelectorAll('[data-film-lines]').forEach((box) => {
                            const on = box.dataset.filmLines === event.target.value;
                            box.hidden = !on;
                            box.querySelectorAll('input').forEach((field) => { field.disabled = !on; });
                        });
                    });
                    const meals = document.querySelector('[data-own-meals]');
                    meals?.addEventListener('change', (event) => {
                        const max = Number(meals.dataset.max) || 4;
                        const on = [...meals.querySelectorAll('input:checked')];
                        if (on.length > max) event.target.checked = false;
                        meals.querySelectorAll('label').forEach((label) => label.classList.toggle('on', label.querySelector('input').checked));
                    });
                })();
            </script>
        @endif
        <p class="hint">{{ __('المعاينة بتفتح صفحتك بالشكل الجديد بدون ما تغيّر إشي: الزباين بيضلوا يشوفوا الشكل الحالي لحد ما تكبس «استخدم هاد الشكل».') }}</p>
    @endif
</main>
</body>
</html>
