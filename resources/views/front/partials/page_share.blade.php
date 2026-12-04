{{-- Floating "share this page" button for storefronts. Usage: @include('front.partials.page_share', ['title' => $shop->name]) --}}
@php($pageShareLabel = match (app()->getLocale()) { 'he' => 'שיתוף', 'en' => 'Share', default => 'مشاركة' })
<button type="button" class="oz-page-share" data-share-url="{{ $url ?? url()->current() }}" data-share-title="{{ $title ?? config('app.name', 'Ozman') }}"
    aria-label="{{ $pageShareLabel }}" title="{{ $pageShareLabel }}">
    <span class="oz-page-share-icon"><svg class="oz-share-arrow" viewBox="0 0 24 24" aria-hidden="true"><path d="M13.2 3.6a.9.9 0 0 1 1.5-.66l7.4 6.9a.9.9 0 0 1 0 1.32l-7.4 6.9a.9.9 0 0 1-1.5-.66v-3.5c-4.7 0-8 1.5-10.4 5.1-.3.45-1 .2-.95-.35.75-5.9 4.3-10.5 11.35-11.4z"/></svg></span>
    <span class="oz-share-label">{{ $pageShareLabel }}</span>
</button>
{{-- The shop's star rating, above the share button, once it has reviews. --}}
@if (isset($shop) && $shop instanceof \App\Models\Shop && $shopRating['count'] > 0)
    <a class="oz-shop-rating" href="{{ route('shop.reviews', $shop) }}" aria-label="{{ __('تقييمات :shop', ['shop' => $shop->name]) }}">
        <span class="oz-shop-rating-star">★</span><b>{{ number_format($shopRating['average'], 1) }}</b><small>{{ $shopRating['count'] }}</small>
    </a>
    @once
        @viewStyle('front.partials.page_share')
    @endonce
@endif
{{-- Follow the shop's offers (like the app's 🔔 on a shop): a notice when it puts something on offer. --}}
@if (isset($shop) && $shop instanceof \App\Models\Shop && $shop->exists)
    @php($followLabels = ['follow' => __('تابع'), 'following' => __('متابَع'), 'title' => __('تابع عروض :shop', ['shop' => $shop->name])])
    <button type="button" class="oz-shop-follow" id="ozShopFollow" aria-pressed="false" title="{{ $followLabels['title'] }}" aria-label="{{ $followLabels['title'] }}"
        data-state-url="{{ route('community.shops.follow.show', $shop->id) }}" data-toggle-url="{{ route('community.shops.follow', $shop->id) }}"
        data-login-url="{{ route('community.login', ['return' => '/'.ltrim(request()->path(), '/')]) }}" data-csrf="{{ csrf_token() }}"
        data-follow="{{ $followLabels['follow'] }}" data-following="{{ $followLabels['following'] }}" @if($shopRating['count'] > 0) data-with-rating @endif>
        <span class="oz-shop-follow-bell" aria-hidden="true">🔔</span><span class="oz-shop-follow-label">{{ $followLabels['follow'] }}</span>
    </button>
    <p class="oz-shop-follow-toast" id="ozShopFollowToast" role="status" aria-live="polite" hidden></p>
    {{-- Walk into the shop (3D room). --}}
    <a class="oz-shop-room {{ $shopRating['count'] > 0 ? 'with-rating' : '' }}" href="{{ route('shop.room', $shop) }}" title="{{ __('ادخل المحل وتجوّل فيه') }}" aria-label="{{ __('ادخل المحل وتجوّل فيه') }}">
        <span aria-hidden="true">🚪</span><span>{{ __('ادخل') }}</span>
    </a>
    @once
        @viewStyle('front.partials.page_share')
        <script>
        (() => {
            const btn = document.getElementById('ozShopFollow'), toast = document.getElementById('ozShopFollowToast');
            if (!btn) return;
            let signedIn = false, following = false, timer = null;
            const draw = () => { btn.setAttribute('aria-pressed', following ? 'true' : 'false'); btn.classList.toggle('is-on', following);
                btn.querySelector('.oz-shop-follow-label').textContent = following ? btn.dataset.following : btn.dataset.follow; };
            const say = (text) => { toast.textContent = text; toast.hidden = !text; clearTimeout(timer); timer = setTimeout(() => { toast.hidden = true; }, 3500); };
            const call = (url, body) => fetch(url, {method: body ? 'POST' : 'GET', credentials: 'same-origin',
                headers: {Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': btn.dataset.csrf}, body: body ? JSON.stringify(body) : null});
            call(btn.dataset.stateUrl).then(async (r) => { if (!r.ok) return; signedIn = true; following = !!(await r.json()).following; draw(); }).catch(() => {});
            btn.addEventListener('click', async () => {
                if (!signedIn) { location.href = btn.dataset.loginUrl; return; }
                btn.disabled = true;
                try {
                    const r = await call(btn.dataset.toggleUrl, {follow: !following});
                    const data = await r.json().catch(() => ({}));
                    if (r.status === 401) { location.href = btn.dataset.loginUrl; return; }
                    if (!r.ok) throw new Error(data.message || '');
                    following = !!data.following; draw(); say(data.message || '');
                } catch (e) { say(e.message || @json(__('صار خطأ، جرّب كمان مرة.'))); } finally { btn.disabled = false; }
            });
        })();
        </script>
    @endonce
@endif
@once
    @include('front.partials.product_like_assets')
    @include('front.partials.shopping_assistant')
    @include('front.partials.fulla_intro')
@endonce
