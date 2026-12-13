{{--
    The "noir" look of a restaurant's page, top part: each chosen meal gets a screen of its own. The screen stays put
    while the customer scrolls; a meal with confirmed parts is put together in 3D part by part, a meal with only a
    photo eases in. The menu, basket and order flow under it are the page's own, re-skinned by templates/noir/noir.css.
    Needs $shop, $showcase (products), $copy, $locale from the page. Without JavaScript or with reduced motion the
    meals are simply listed one under the other.
--}}
@php
    $nxHeadlines = \App\Support\ShopTemplates::headlines($shop, $showcase, $locale);
    $nxCopy = match ($locale) {
        'he' => ['menu' => 'התפריט', 'about' => 'עלינו', 'scroll' => 'גללו למטה', 'skip' => 'לתפריט המלא', 'offer' => 'מבצע', 'open' => 'פתוח', 'closed' => 'סגור', 'order' => 'ההזמנה', 'welcome' => ['ברוכים', 'הבאים.'], 'inside' => 'מה בפנים', 'best' => 'הכי טעים אצלנו'],
        'en' => ['menu' => 'Menu', 'about' => 'About', 'scroll' => 'Scroll down', 'skip' => 'Full menu', 'offer' => 'Offer', 'open' => 'Open', 'closed' => 'Closed', 'order' => 'Order', 'welcome' => ['Good food,', 'made here.'], 'inside' => 'What\'s inside', 'best' => 'Our best'],
        default => ['menu' => 'المنيو', 'about' => 'عن المطعم', 'scroll' => 'انزل لتحت', 'skip' => 'المنيو كامل', 'offer' => 'عرض', 'open' => 'مفتوح', 'closed' => 'مسكّر', 'order' => 'طلبك', 'welcome' => ['أهلاً', 'وسهلاً.'], 'inside' => 'شو جوّاها', 'best' => 'الأطيب عنا'],
    };
    // The shop's own touches: its welcome words and the picture or video of its front (else its meals' photos).
    $nxLook = \App\Support\ShopTemplates::look($shop, $locale);
    $nxTitle = $nxLook['title'] ?? $nxCopy['welcome'];
    $nxTagline = $nxLook['tagline'] ?? (filled($shop->description) ? \Illuminate\Support\Str::limit($shop->description, 150) : null);
    $nxPlates = $showcase->filter(fn ($p) => filled($p->main_image))->take(3)->values();
    $nxFront = $nxLook['hero'] || $nxPlates->isNotEmpty();
    $nxMoney = fn ($value) => rtrim(rtrim(number_format((float) $value, 2), '0'), '.');
@endphp
<section @class(['nx', 'nx-long' => $showcase->contains(fn ($p) => ! empty($p->photo_layers['layers']))]) id="nxShow" style="--nx-n: {{ max(1, $showcase->count() + ($showcase->isNotEmpty() ? 1 : 0)) }}" aria-label="{{ $shop->name }}">
    <div class="nx-pin">
        <header class="nx-bar">
            <a class="nx-brand" href="{{ $shop->publicUrl() }}">
                @if($shop->logo)<img src="{{ asset($shop->logo) }}" alt="">@endif
                <span>{{ $shop->name }}</span>
            </a>
            <nav class="nx-nav">
                <a href="#nxMenu">{{ $nxCopy['menu'] }}</a>
                <a href="#nxAbout">{{ $nxCopy['about'] }}</a>
            </nav>
            <div class="nx-tools">
                <div class="nx-lang" aria-label="{{ ['ar' => 'اختيار اللغة', 'he' => 'בחירת שפה', 'en' => 'Choose language'][$locale] ?? 'Choose language' }}">
                    @foreach(['ar' => 'ع', 'he' => 'ע', 'en' => 'EN'] as $code => $short)
                        <a href="{{ route('lang.switch', ['locale' => $code, 'return_to' => request()->getRequestUri()]) }}" data-public-locale="{{ $code }}" lang="{{ $code }}" hreflang="{{ $code }}" @class(['on' => $locale === $code]) @if($locale === $code) aria-current="true" @endif>{{ $short }}</a>
                    @endforeach
                </div>
                <span class="nx-open {{ $shop->is_accepting_orders ? '' : 'is-closed' }}"><i aria-hidden="true"></i>{{ $shop->is_accepting_orders ? $nxCopy['open'] : $nxCopy['closed'] }}</span>
                <button class="nx-cart" type="button" data-nx-cart aria-label="{{ $copy['view_order'] }}"><i class="ti ti-shopping-bag" aria-hidden="true"></i><span>{{ $nxCopy['order'] }}</span><b data-nx-count>0</b></button>
            </div>
        </header>

        <div class="nx-stage">
            <div class="nx-copy">
                @if($showcase->isNotEmpty())
                    {{-- The front of the shop: its own words, before the meals. --}}
                    <article class="nx-ch nx-front on" data-nx-ch="front" data-front>
                        <p class="nx-kicker">@if(filled($shop->city))<span>{{ $shop->city }}</span>@endif<span @class(['nx-open', 'is-closed' => ! $shop->is_accepting_orders])><i aria-hidden="true"></i>{{ $shop->is_accepting_orders ? $nxCopy['open'] : $nxCopy['closed'] }}</span></p>
                        <h1 class="nx-title"><span>{{ $nxTitle[0] }}</span>@if(filled($nxTitle[1] ?? ''))<span>{{ $nxTitle[1] }}</span>@endif</h1>
                        @if($nxTagline)<p class="nx-lead">{{ $nxTagline }}</p>@endif
                        <div class="nx-buy">
                            <a class="nx-add" href="#nxMenu">{{ $nxCopy['skip'] }} <i class="ti ti-arrow-down" aria-hidden="true"></i></a>
                            <button class="nx-ghost" type="button" data-nx-go="1">{{ $nxCopy['best'] }}</button>
                        </div>
                    </article>
                @endif
                @forelse($showcase as $product)
                    @php
                        $nxPrice = (float) ($product->discount_price ?: $product->price);
                        $nxMeal = \App\Services\Products\MealParts::forCustomers($product);
                        // The meal's photo cut into its parts: the real meal is put together on screen.
                        $nxLayers = is_array($product->photo_layers) && ! empty($product->photo_layers['layers'])
                            ? ['ratio' => (float) ($product->photo_layers['ratio'] ?? 1), 'lift' => (float) ($product->photo_layers['lift'] ?? 0), 'base' => (int) ($product->photo_layers['base'] ?? 1), 'press' => (float) ($product->photo_layers['press'] ?? 1),
                                'whole' => ! empty($product->photo_layers['whole']['src']) ? ['src' => asset($product->photo_layers['whole']['src'])] + \Illuminate\Support\Arr::only($product->photo_layers['whole'], ['x', 'y', 'w', 'h']) : null,
                                'layers' => collect($product->photo_layers['layers'])->map(fn ($l) => ['src' => asset($l['src']), 'x' => $l['x'], 'y' => $l['y'], 'w' => $l['w'], 'h' => $l['h'], 'dy' => $l['dy'], 'order' => $l['order'] ?? null])->all()]
                            : null;
                    @endphp
                    <article class="nx-ch" data-nx-ch="{{ $product->id }}"
                        @if($nxMeal) data-meal='@json($nxMeal)' @endif
                        @if($nxLayers) data-layers='@json($nxLayers)' @endif
                        @if($product->main_image) data-image="{{ asset($product->main_image) }}" @endif>
                        <p class="nx-kicker"><b>{{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}</b><span>{{ $product->category?->localized('name') }}</span>@if($product->discount_price)<em>{{ $nxCopy['offer'] }}</em>@endif</p>
                        <h2 class="nx-title"><span>{{ $nxHeadlines[$product->id][0] ?? '' }}</span>@if(filled($nxHeadlines[$product->id][1] ?? ''))<span>{{ $nxHeadlines[$product->id][1] }}</span>@endif</h2>
                        <h3 class="nx-name">{{ $product->localized('name') }}</h3>
                        @if(filled($product->localized('description')))<p class="nx-desc">{{ \Illuminate\Support\Str::limit($product->localized('description'), 110) }}</p>@endif
                        @if($product->main_image)<img class="nx-still" src="{{ asset($product->main_image) }}" alt="{{ $product->localized('name') }}" loading="lazy">@endif
                        <div class="nx-buy">
                            <p class="nx-price"><strong>{{ $nxMoney($nxPrice) }}</strong><span>₪</span>@if($product->discount_price)<s>{{ $nxMoney($product->price) }}</s>@endif</p>
                            <button class="nx-add" type="button" data-nx-add="{{ $product->id }}" @disabled(! $shop->is_accepting_orders)><i class="ti ti-plus" aria-hidden="true"></i> {{ $copy['add_to_order'] }}</button>
                        </div>
                    </article>
                @empty
                    <article class="nx-ch on">
                        <p class="nx-kicker"><span>{{ $shop->city }}</span></p>
                        <h2 class="nx-title"><span>{{ $nxCopy['welcome'][0] }}</span><span>{{ $nxCopy['welcome'][1] }}</span></h2>
                        <h3 class="nx-name">{{ $shop->name }}</h3>
                        @if(filled($shop->description))<p class="nx-desc">{{ \Illuminate\Support\Str::limit($shop->description, 140) }}</p>@endif
                        <div class="nx-buy"><a class="nx-add" href="#nxMenu">{{ $nxCopy['skip'] }}</a></div>
                    </article>
                @endforelse
            </div>
            @if($showcase->isNotEmpty())
                <div class="nx-visual" aria-hidden="true">
                    <div class="nx-disc"></div>
                    <div class="nx-hero oz-no-motion" id="nxHero" hidden>
                        @if($nxLook['hero'])
                            <div class="nx-arch">
                                @if($nxLook['hero']['type'] === 'video')
                                    <video src="{{ $nxLook['hero']['url'] }}" muted loop playsinline autoplay preload="metadata"></video>
                                @else
                                    <img src="{{ $nxLook['hero']['url'] }}" alt="">
                                @endif
                            </div>
                        @elseif($nxPlates->isNotEmpty())
                            <div @class(['nx-plates', 'n'.$nxPlates->count()])>
                                @foreach($nxPlates as $plate)<img src="{{ asset($plate->main_image) }}" alt="">@endforeach
                            </div>
                        @endif
                    </div>
                    <div class="nx-3d" id="nx3d"></div>
                    <img class="nx-photo" id="nxPhoto" alt="" hidden>
                    <div class="nx-layers-box oz-no-motion" id="nxLayers" hidden><div class="nx-layers"><div class="nx-pieces"></div><img class="nx-whole" alt="" hidden></div></div>
                    <ol class="nx-parts" id="nxParts" data-label="{{ $nxCopy['inside'] }}"></ol>
                </div>
            @endif
        </div>

        <footer class="nx-foot">
            @if($showcase->isNotEmpty())
                <div class="nx-dots" role="tablist">
                    <button type="button" role="tab" data-nx-go="0" aria-label="{{ $shop->name }}" class="on"></button>
                    @foreach($showcase as $product)
                        <button type="button" role="tab" data-nx-go="{{ $loop->iteration }}" aria-label="{{ $product->localized('name') }}"></button>
                    @endforeach
                </div>
            @endif
            <a class="nx-skip" href="#nxMenu">{{ $nxCopy['skip'] }} <i class="ti ti-arrow-down" aria-hidden="true"></i></a>
            @if($showcase->isNotEmpty())<span class="nx-hint">{{ $nxCopy['scroll'] }}</span>@endif
        </footer>
    </div>
</section>
