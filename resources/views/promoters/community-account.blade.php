@extends('promoters.layout')
@section('title', __('حسابي • مجتمع أوزمان'))
@section('content')
@php
    $pendingCreator = $user->isPromoter() && $user->promoterProfile?->isPending();
    $isCreator = $user->isPromoter() && $creator && ! $pendingCreator;
    $roleChip = $isCreator ? ['🎬', __('مروّج'), 'is-creator'] : ($pendingCreator ? ['⏳', __('مروّج قيد المراجعة'), 'is-pending'] : ['🛍', __('عميل'), 'is-customer']);
    $tabs = ['overview' => __('الرئيسية'), 'orders' => __('طلباتي'), 'likes' => __('المفضلة'), 'following' => __('بتابعهم'), 'points' => __('نقاطي'), 'settings' => __('الإعدادات')];
    $openOrders = $orders->getCollection()->whereNotIn('status', ['completed', 'delivered', 'cancelled', 'not_delivered'])->count();
    $toRate = $orders->getCollection()->filter(fn ($o) => in_array($o->status, ['completed', 'delivered'], true) && ! isset($reviewed[$o->id]))->count();
@endphp
{{-- Account hub: who you are, what you can do now, then tabs for the details. --}}
<section class="hub-identity">
    @include('promoters.customer-avatar', ['class' => 'is-large'])
    <div class="hub-identity-text">
        <h1>{{ $user->name }}</h1>
        <p>@if($user->username)<span class="handle" dir="ltr">{{ '@'.$user->username }}</span>@endif <span class="role-chip {{ $roleChip[2] }}">{{ $roleChip[0] }} {{ $roleChip[1] }}</span></p>
    </div>
    <a class="hub-points" href="{{ route('community.account', ['tab' => 'points']) }}" title="{{ __('رصيد النقاط') }}"><strong>⭐ {{ number_format($points['balance']) }}</strong><span>{{ __('نقطة') }}@if($points['pending']) · {{ __(':count معلّقة', ['count' => number_format($points['pending'])]) }}@endif</span></a>
</section>

@if($pendingCreator)<section class="panel pending-banner" role="status"><h2>{{ __('⏳ طلبك كمروّج قيد المراجعة') }}</h2><p>{{ __('الإدارة بتراجع طلبك، وأول ما ينقبل بيوصلك إيميل وبتفتح لوحتك وصفحتك') }} <bdi dir="ltr">/promoters/{{ $user->promoterProfile->slug }}</bdi>. {{ __('لهلأ حسابك شغّال كعميل: تابع المروّجين واجمع نقاط.') }}</p></section>@endif

<div class="hub-tabs segmented" role="tablist" aria-label="{{ __('أقسام حسابي') }}">
    @foreach($tabs as $key => $label)
        <a role="tab" href="{{ route('community.account', ['tab' => $key]) }}" data-hub-tab="{{ $key }}" aria-selected="{{ $tab === $key ? 'true' : 'false' }}" @class(['is-active' => $tab === $key])>{{ $label }}@if($key === 'overview' && $unread) <span class="pending-count">{{ $unread }}</span>@endif</a>
    @endforeach
</div>

{{-- الرئيسية --}}
<div class="hub-panel" data-hub-panel="overview" role="tabpanel" @if($tab !== 'overview') hidden @endif>
    @if($isCreator)
        <section class="hub-section">
            <div class="hub-section-head"><h2>{{ __('🎬 مساحتك كمروّج') }}</h2><a class="text-link" href="{{ $creator->publicUrl() }}">{{ __('شوف صفحتك ←') }}</a></div>
            <div class="hub-stats">
                <div><strong>{{ number_format($creator->followerTotal()) }}</strong><span>{{ __('متابع') }}</span></div>
                <div><strong>{{ number_format($creator->page_views) }}</strong><span>{{ __('زيارة') }}</span></div>
                <div><strong>{{ number_format($creator->gift_points) }}</strong><span>{{ __('🎁 نقاط هدايا') }}</span></div>
                <div><strong>{{ number_format($creator->posts_count) }}</strong><span>{{ __('منشور') }}</span></div>
            </div>
            <div class="hub-tiles">
                <a class="hub-tile is-primary" href="{{ route('promoter.manage', $creator) }}#storyComposer"><span aria-hidden="true">＋</span><b>{{ __('انشر حكاية') }}</b><small>{{ __('ستوري أو فيديو عن محل') }}</small></a>
                <a class="hub-tile" href="{{ route('promoter.manage', $creator) }}"><span aria-hidden="true">📊</span><b>{{ __('لوحتي') }}</b><small>{{ __('الوصول، الهدايا، المتابعين') }}</small></a>
                <a class="hub-tile" href="{{ $creator->publicUrl() }}"><span aria-hidden="true">👀</span><b>{{ __('صفحتي') }}</b><small dir="ltr">/promoters/{{ $creator->slug }}</small></a>
            </div>
        </section>
    @endif

    <section class="hub-section">
        <div class="hub-section-head"><h2>{{ __('🧺 تسوّقي') }}</h2></div>
        <div class="hub-tiles">
            <a class="hub-tile" href="{{ route('community.account', ['tab' => 'orders']) }}" data-hub-go="orders"><span aria-hidden="true">🧾</span><b>{{ __('طلباتي من المحلات') }}@if($toRate) <span class="pending-count">{{ $toRate }}</span>@endif</b><small>{{ $openOrders ? __(':count طلب ماشي هلّق', ['count' => $openOrders]) : ($toRate ? __('قيّم طلباتك اللي وصلتك') : __('حالة الطلب وأعد الطلب')) }}</small></a>
            <a class="hub-tile" href="{{ route('community.account', ['tab' => 'likes']) }}" data-hub-go="likes"><span aria-hidden="true">❤️</span><b>{{ __('المفضلة') }}</b><small>{{ $liked->count() ? __(':count منتج حبّيته', ['count' => $liked->count()]) : __('المنتجات اللي بتحبها') }} · {{ __(':count محل بتابعه', ['count' => $followedShops->count()]) }}</small></a>
            @if($invite['enabled'])<a class="hub-tile" href="{{ route('community.account', ['tab' => 'points']) }}#invite" data-hub-go="points"><span aria-hidden="true">🎁</span><b>{{ __('ادعي صاحبك') }}</b><small>{{ __('واكسب :points نقطة', ['points' => number_format($invite['points'])]) }}</small></a>
            @else<a class="hub-tile" href="{{ route('home') }}"><span aria-hidden="true">🏬</span><b>{{ __('تصفّح المحلات') }}</b><small>{{ __('اسأل فُلّة وهي بتلاقيلك') }}</small></a>@endif
        </div>
    </section>

    <section class="hub-section">
        <div class="hub-section-head"><h2>{{ __('🛍 المتجر الحر') }}</h2><a class="text-link" href="{{ route('market.index') }}">{{ __('تصفّح المتجر ←') }}</a></div>
        <div class="hub-tiles">
            <a class="hub-tile" href="{{ route('market.purchases') }}"><span aria-hidden="true">📦</span><b>{{ __('طلباتي') }}</b><small>{{ $market['purchases'] ? __(':count طلب مفتوح', ['count' => $market['purchases']]) : __('اللي طلبته من غيرك') }}</small></a>
            <a class="hub-tile" href="{{ route('market.sales') }}"><span aria-hidden="true">📥</span><b>{{ __('طلبات وصلتني') }}@if($market['sales']) <span class="pending-count">{{ $market['sales'] }}</span>@endif</b><small>{{ $market['sales'] ? __('بانتظار ردك') : __('طلبات على منتجاتك') }}</small></a>
            <a class="hub-tile" href="{{ $market['listings'] ? route('market.mine') : route('market.create') }}"><span aria-hidden="true">🏷</span><b>{{ $market['listings'] ? __('منتجاتي') : __('بيع منتج') }}</b><small>{{ $market['listings'] ? __(':count منتج معروض', ['count' => $market['listings']]) : __('صوّر وحط سعر') }}</small></a>
        </div>
    </section>

    @if($user->isCustomer())
        <section class="hub-section hub-become">
            <div><h2>{{ __('✨ بدك تصير مروّج؟') }}</h2><p>{{ __('احكي عن المحلات اللي بتحبها بستوريات وفيديوهات، واجمع متابعين وهدايا. الإدارة بتراجع الطلب.') }}</p></div>
            <details @if($errors->has('username') && old('become')) open @endif><summary class="button">{{ __('قدّم طلب') }}</summary>
                <form method="post" action="{{ route('community.become-promoter') }}" class="stack">@csrf<input type="hidden" name="become" value="1">
                    <label>{{ __('اسم المستخدم (بيصير رابط صفحتك)') }}<span class="username-field" dir="ltr"><span aria-hidden="true">@</span><input name="username" value="{{ old('username', $user->username) }}" maxlength="30" autocapitalize="none" spellcheck="false" required></span></label>
                    <label>{{ __('نبذة قصيرة (اختياري)') }}<textarea name="bio" rows="2" maxlength="600" placeholder="{{ __('شو بتحب تحكي عنه؟') }}">{{ old('bio') }}</textarea></label>
                    <button class="button" type="submit">{{ __('أرسل الطلب') }}</button>
                </form>
            </details>
        </section>
    @endif

    <section class="hub-section" id="updates">
        <div class="hub-section-head"><h2>{{ __('🔔 آخر التحديثات') }}</h2></div>
        <div class="stack">@forelse($updates as $update)<article class="community-update {{ $update->read_at ? '' : 'is-unread' }}"><span aria-hidden="true">{{ $update->post->kind==='story'?'◉':'▷' }}</span><div><strong>{{ $update->post->profile->display_name }}</strong><p>{{ $update->post->kind==='story'?__('نشر ستوري جديدة'):__('نشر محتوى جديد') }} · {{ $update->created_at->diffForHumans() }}</p></div><form method="post" action="{{ route('community.read',$update) }}">@csrf<button class="button small outline">{{ __('شاهد') }}</button></form></article>@empty<div class="quiet-empty">{{ __('أول ما ينزل جديد من الحسابات اللي بتتابعها، بتلاقيه هون.') }} <a class="text-link" href="{{ route('promoters.index') }}">{{ __('اكتشف المروّجين') }}</a></div>@endforelse</div>
        @include('promoters.pagination',['items'=>$updates])
    </section>
</div>

{{-- طلباتي: the shop orders, like the app's "My orders": status, follow the delivery, rate it, order it again. --}}
<div class="hub-panel" data-hub-panel="orders" role="tabpanel" @if($tab !== 'orders') hidden @endif>
    <section class="hub-section" id="orders">
        <div class="hub-section-head"><h2>{{ __('طلباتي من المحلات') }} <span class="count">{{ $orders->total() }}</span></h2></div>
        <div class="stack">
        @forelse($orders as $order)
            @php($done = in_array($order->status, ['completed', 'delivered'], true))
            <article class="shop-order is-{{ $order->status }}" data-order="{{ $order->id }}">
                <div class="shop-order-head">
                    <div><strong>@if($order->shop?->is_active)<a href="{{ $order->shop->publicUrl() }}">{{ $order->shop->name }}</a>@else{{ $order->shop?->name ?? __('محل') }}@endif</strong>
                        <p><bdi dir="ltr">#{{ $order->order_number }}</bdi> · <time datetime="{{ $order->created_at?->toIso8601String() }}">{{ $order->created_at?->format('Y-m-d') }}</time> · {{ __(':count صنف', ['count' => (int) collect($order->items ?? [])->sum(fn ($i) => (int) ($i['qty'] ?? 1))]) }}</p></div>
                    <div class="shop-order-side"><span class="order-status is-{{ $order->status }}">{{ $order->statusLabel() }}</span><b>{{ rtrim(rtrim(number_format((float) $order->total, 2, '.', ''), '0'), '.') }} ₪</b></div>
                </div>
                <div class="shop-order-actions">
                    @if($order->order_type && $order->shop?->catalog_type === 'restaurant' && ! $done && $order->status !== 'cancelled')<a class="button small" href="{{ \Illuminate\Support\Facades\URL::signedRoute('restaurant.orders.track', $order) }}">{{ __('🛵 تتبّع الطلب') }}</a>@endif
                    @if($order->shop?->is_active)<button class="button small outline" type="button" data-reorder="{{ route('community.orders.reorder', $order) }}">{{ __('🔁 اطلب مرة ثانية') }}</button>@endif
                    @if($done && isset($reviewed[$order->id]))<span class="order-rated">{{ __('قيّمته') }} <b>{{ str_repeat('★', (int) $reviewed[$order->id]) }}</b></span>@endif
                </div>
                @if($done && ! isset($reviewed[$order->id]))
                    <form class="order-review" data-review="{{ route('community.orders.review', $order) }}">
                        <fieldset class="review-stars"><legend>{{ __('كيف كان الطلب؟') }}</legend>
                            @for($star = 5; $star >= 1; $star--)<input type="radio" id="rate{{ $order->id }}-{{ $star }}" name="rating" value="{{ $star }}" required><label for="rate{{ $order->id }}-{{ $star }}" title="{{ $star }}">★</label>@endfor
                        </fieldset>
                        <textarea name="comment" rows="2" maxlength="1000" placeholder="{{ __('اكتب كلمة للمحل (اختياري)') }}"></textarea>
                        <button class="button small" type="submit">{{ __('أرسل التقييم') }}</button>
                        <p class="order-msg" role="status" aria-live="polite"></p>
                    </form>
                @endif
                <p class="order-msg" data-order-msg role="status" aria-live="polite"></p>
            </article>
        @empty
            <div class="quiet-empty">{{ __('لسه ما طلبت من أي محل. اسأل فُلّة وهي بتجهزلك السلة.') }} <a class="text-link" href="{{ route('home') }}">{{ __('تصفّح المحلات') }}</a></div>
        @endforelse
        </div>
        @include('promoters.pagination', ['items' => $orders])
    </section>
    @if($bookings->isNotEmpty())
    <section class="hub-section" id="bookings">
        <div class="hub-section-head"><h2>{{ __('💇 مواعيدي') }} <span class="count">{{ $bookings->count() }}</span></h2></div>
        <div class="stack">@foreach($bookings as $booking)
            <article class="shop-order is-{{ $booking->status }} {{ $booking->appointment_at->isPast() ? 'is-past' : '' }}"><div class="shop-order-head">
                <div><strong>{{ $booking->service }}</strong><p>@if($booking->shop?->is_active)<a href="{{ $booking->shop->publicUrl() }}">{{ $booking->shop->name }}</a>@else{{ $booking->shop?->name }}@endif · <time datetime="{{ $booking->appointment_at->toIso8601String() }}">{{ $booking->appointment_at->format('Y-m-d H:i') }}</time></p></div>
                <div class="shop-order-side"><span class="order-status is-{{ $booking->status }}">{{ \App\Models\SalonAppointment::statusLabels()[$booking->status] ?? $booking->status }}</span></div>
            </div></article>
        @endforeach</div>
    </section>
    @endif
</div>

{{-- المفضلة: the products you liked and the shops whose offers you follow. --}}
<div class="hub-panel" data-hub-panel="likes" role="tabpanel" @if($tab !== 'likes') hidden @endif>
    <section class="hub-section">
        <div class="hub-section-head"><h2>{{ __('❤️ منتجات حبّيتها') }} <span class="count">{{ $liked->count() }}</span></h2></div>
        @if($liked->isNotEmpty())
        <div class="liked-grid">@foreach($liked as $product)
            <a class="liked-card" href="{{ route('share.product', $product) }}">
                @if($product->main_image)<img src="{{ asset($product->main_image) }}" alt="" loading="lazy">@else<span class="liked-ph" aria-hidden="true">{{ mb_substr($product->name, 0, 1) }}</span>@endif
                <b>{{ $product->localized('name') }}</b>
                <small>{{ $product->shop?->name }}</small>
                @php([$price, $sale] = [(float) $product->price, (float) $product->discount_price])
                <span class="liked-price">@if($sale > 0 && $sale < $price){{ rtrim(rtrim(number_format($sale, 2, '.', ''), '0'), '.') }} ₪ <s>{{ rtrim(rtrim(number_format($price, 2, '.', ''), '0'), '.') }} ₪</s>@else{{ rtrim(rtrim(number_format($price, 2, '.', ''), '0'), '.') }} ₪@endif</span>
            </a>
        @endforeach</div>
        @else
            <div class="quiet-empty">{{ __('اضغط ❤️ على أي منتج بيعجبك، وبتلاقيه هون.') }}</div>
        @endif
    </section>
    <section class="hub-section" id="shops">
        <div class="hub-section-head"><h2>{{ __('🔔 محلات بتابع عروضها') }} <span class="count">{{ $followedShops->count() }}</span></h2></div>
        <div class="stack">@forelse($followedShops as $followed)
            <article class="shop-order"><div class="shop-order-head">
                <div><strong><a href="{{ $followed->publicUrl() }}">{{ $followed->name }}</a></strong><p>{{ __('بيوصلك إشعار لما ينزّل عرض جديد.') }}</p></div>
                <div class="shop-order-side"><button class="text-link" type="button" data-unfollow="{{ route('community.shops.follow', $followed->id) }}">{{ __('إلغاء المتابعة') }}</button></div>
            </div></article>
        @empty
            <div class="quiet-empty">{{ __('افتح صفحة أي محل واضغط 🔔 تابع، وبيوصلك جديد عروضه.') }}</div>
        @endforelse</div>
    </section>
</div>

{{-- بتابعهم --}}
<div class="hub-panel" data-hub-panel="following" role="tabpanel" @if($tab !== 'following') hidden @endif>
    <section class="hub-section"><div class="hub-section-head"><h2>{{ __('بتابعهم') }} <span class="count">{{ $profiles->total() }}</span></h2></div>
    <div class="community-following">@forelse($profiles as $profile)<article class="account-card"><div class="account-heading"><div class="avatar-ring">@include('promoters.avatar')</div><div><h3>{{ $profile->display_name }}</h3><a class="text-link" href="{{ $profile->publicUrl() }}">{{ __('افتح الصفحة ←') }}</a></div></div><form action="{{ route('promoters.follow.destroy',$profile) }}" method="post">@csrf @method('DELETE')<button class="text-link">{{ __('إلغاء المتابعة') }}</button></form></article>@empty<p class="quiet-empty">{{ __('لسه ما تابعت حدا.') }} <a class="text-link" href="{{ route('promoters.index') }}">{{ __('اختار مروّج وابدأ المتابعة') }}</a></p>@endforelse</div>
    @include('promoters.pagination',['items'=>$profiles])</section>
</div>

{{-- نقاطي --}}
<div class="hub-panel" data-hub-panel="points" role="tabpanel" @if($tab !== 'points') hidden @endif>
    <section class="hub-section loyalty-summary" aria-labelledby="loyaltyTitle"><h2 id="loyaltyTitle">{{ __('نقاطي') }} ⭐</h2>
        <div class="loyalty-balance"><div><strong>{{ number_format($points['balance']) }}</strong><span>{{ __('الرصيد المؤكد') }}</span></div><div class="is-pending"><strong>{{ number_format($points['pending']) }}</strong><span>{{ __('نقاط معلّقة') }}</span></div></div>
        <small>{{ __('بتكسب نقاط على طلباتك من المحلات المشاركة. المعلّقة بتتأكد لما المحل يسلّم الطلب، وبتنلغي إذا انلغى.') }}</small>
        @if(($points['shops'] ?? collect())->where('balance', '>', 0)->isNotEmpty())<div class="shop-balances"><h3>{{ __('نقاطك حسب المحل') }}</h3><ul>@foreach($points['shops']->where('balance', '>', 0) as $bucket)<li><span>{{ $bucket['shop_name'] ?? __('أوزمان') }}</span><b>⭐ {{ number_format($bucket['balance']) }}</b></li>@endforeach</ul><small>{{ __('كل النقاط بتنفع هدايا للمروّجين. والخصم بمحل معيّن بيكون من نقاط هالمحل بس.') }}</small></div>@endif
    </section>
    @if($invite['enabled'])
    <section class="hub-section invite-box" id="invite">
        <h2>{{ __('🎁 ادعي صاحبك') }}</h2>
        <p>{{ __('ابعت رابطك لصاحبك. لما يسجّل ويطلب أول طلب، بتاخد :points نقطة.', ['points' => number_format($invite['points'])]) }}</p>
        <div class="invite-code"><span>{{ __('كودك') }}</span><b dir="ltr">{{ $invite['code'] }}</b></div>
        <div class="invite-link"><input type="text" readonly dir="ltr" value="{{ $invite['link'] }}" aria-label="{{ __('رابط الدعوة') }}" data-invite-link>
            <button class="button small" type="button" data-invite-copy>{{ __('انسخ') }}</button>
            <button class="button small outline" type="button" data-invite-share data-share-text="{{ __('تعال جرّب أوزمان، سجّل من رابطي:') }}">{{ __('شارك') }}</button></div>
        <small>{{ __(':joined سجّلوا من رابطك · :rewarded أخدت نقاطهم', ['joined' => $invite['joined'], 'rewarded' => $invite['rewarded']]) }}</small>
        <p class="order-msg" data-invite-msg role="status" aria-live="polite"></p>
    </section>
    @endif
    <section class="hub-section" id="points"><h2>{{ __('سجل النقاط') }}</h2><div class="stack">@forelse($pointEntries as $entry)<article class="points-entry is-{{ $entry->status }} {{ $entry->points < 0 ? 'is-negative' : '' }}"><div><strong>{{ $entry->typeLabel() }}@if($entry->shop) · {{ $entry->shop->name }}@endif</strong><p><time datetime="{{ $entry->created_at->toIso8601String() }}">{{ $entry->created_at->format('Y-m-d') }}</time>@if($entry->order) · {{ __('طلب') }} <bdi dir="ltr">{{ $entry->order->order_number }}</bdi>@endif</p>@if($entry->note)<p>{{ $entry->note }}</p>@endif</div><div class="points-amount"><b dir="ltr">{{ $entry->points > 0 ? '+' : '' }}{{ number_format($entry->points) }}</b><span>{{ $entry->statusLabel() }}</span></div></article>@empty<div class="quiet-empty">{{ __('لسه ما في نقاط. اطلب من محل مشارك وأنت مسجّل دخول واكسب نقاط على كل طلب.') }}</div>@endforelse</div>@include('promoters.pagination',['items'=>$pointEntries])</section>
</div>

{{-- الإعدادات --}}
<div class="hub-panel" data-hub-panel="settings" role="tabpanel" @if($tab !== 'settings') hidden @endif>
<div class="studio-columns">
    <div class="stack">
        @if($user->isCustomer())
        <section class="panel customer-avatar-panel"><h2>{{ __('صورتك') }}</h2>
            <form method="post" action="{{ route('community.avatar.update') }}" enctype="multipart/form-data" class="stack">@csrf @method('PUT')
            @include('promoters.avatar-picker', ['label' => __('أضف صورة')])
            <button class="button" type="submit" data-avatar-save hidden>{{ __('حفظ الصورة') }}</button></form>
            @if($user->avatar_path)<form method="post" action="{{ route('community.avatar.destroy') }}">@csrf @method('DELETE')<button class="text-link danger" type="submit">{{ __('حذف الصورة') }}</button></form>@endif
        </section>
        @endif
        {{-- What Fulla remembers about me (from what I told her): see it, delete it, or turn it off. --}}
        <section class="panel fulla-memory" id="fulla-memory"><h2>{{ __('🧠 شو بتعرف فلة عني') }}</h2>
            <p class="muted">{{ __('فلة بتتذكر الإشيات اللي بتحكيلها إياها عن حالك (مقاسك، شو بتحب، شو ما بتاكل، طلبك المعتاد) لحتى تساعدك أسرع. إنت بتشوفها هون وبتمسحها وقت ما بدك.') }}</p>
            <form method="post" action="{{ route('community.fulla-memory.toggle') }}" class="memory-switch">@csrf @method('PUT')
                <input type="hidden" name="enabled" value="{{ $user->fulla_memory ? 0 : 1 }}">
                <span>{{ $user->fulla_memory ? __('الذاكرة شغّالة') : __('الذاكرة مطفية') }}</span>
                <button class="button small {{ $user->fulla_memory ? 'outline' : '' }}" type="submit">{{ $user->fulla_memory ? __('طفّيها') : __('شغّلها') }}</button>
            </form>
            @php($memories = $user->fullaMemories()->latest('updated_at')->get())
            @if($memories->isEmpty())
                <p class="quiet-empty">{{ __('لسا ما بتعرف إشي عنك.') }}</p>
            @else
                <ul class="memory-list">@foreach($memories as $memory)
                    <li><span><small>{{ \App\Models\CustomerMemory::kindLabels()[$memory->kind] ?? $memory->kind }}</small>{{ $memory->fact }}</span>
                        <form method="post" action="{{ route('community.fulla-memory.destroy', $memory->id) }}">@csrf @method('DELETE')<button class="text-link danger" type="submit" aria-label="{{ __('امسح: :fact', ['fact' => $memory->fact]) }}">{{ __('امسح') }}</button></form></li>
                @endforeach</ul>
                <form method="post" action="{{ route('community.fulla-memory.clear') }}">@csrf @method('DELETE')<button class="text-link danger" type="submit">{{ __('خلّي فلة تنسى كل إشي') }}</button></form>
            @endif
        </section>
        <section class="panel"><h2>{{ __('ملفي الشخصي') }}</h2><form method="post" action="{{ route('community.update') }}" class="stack">@csrf @method('PUT')
            <label>{{ __('الاسم') }}<input name="name" value="{{ old('name',$user->name) }}" maxlength="100" required autocomplete="name"></label>
            @unless($user->isPromoter())<label>{{ __('اسم المستخدم') }}<span class="username-field" dir="ltr"><span aria-hidden="true">@</span><input name="username" value="{{ old('username',$user->username) }}" maxlength="30" autocomplete="username" autocapitalize="none" spellcheck="false" pattern="[a-zA-Z0-9._]{3,30}"></span></label>@endunless
            <label>{{ __('رقم الجوال (اختياري)') }}<input name="phone" type="tel" value="{{ old('phone',$user->phone) }}" maxlength="30" autocomplete="tel"></label>
            <p class="handle" dir="ltr">{{ $user->email }}</p><button class="button outline">{{ __('حفظ بياناتي') }}</button></form><small>{{ __('بيانات حسابك خاصة، والمروّجين بيشوفوا اسمك الأول بس.') }}</small></section>
    </div>
    <div class="stack">
        @include('promoters.password-form')
        <section class="panel" id="communityPush"><h2>{{ __('خليك قريب 🔔') }}</h2><p>{{ __('فعّل إشعارات الجهاز ليصلك جديد الحسابات اللي بتتابعها، حتى لو الصفحة مسكّرة.') }}</p>
            <button class="button" id="communityPushEnable" type="button">{{ __('تفعيل إشعارات المتابعة') }}</button><button class="button outline" id="communityPushDisable" type="button" hidden>{{ __('إيقافها على هذا الجهاز') }}</button><p id="communityPushStatus" role="status" aria-live="polite">{{ __('الإشعارات داخل حسابك موجودة حتى بدون تفعيل الجهاز.') }}</p></section>
    </div>
</div>
</div>
@endsection
@section('scripts')
<script>
// Tabs switch in place; the URL keeps the tab so refresh and back work.
document.querySelectorAll('[data-hub-tab]').forEach(link=>link.addEventListener('click',e=>{e.preventDefault();const key=link.dataset.hubTab;
document.querySelectorAll('[data-hub-tab]').forEach(l=>{const on=l===link;l.classList.toggle('is-active',on);l.setAttribute('aria-selected',on?'true':'false');});
document.querySelectorAll('[data-hub-panel]').forEach(p=>{p.hidden=p.dataset.hubPanel!==key;});
try{history.replaceState(null,'',link.href);}catch(_){}}));
// Tiles on the home tab open their tab in place too.
document.querySelectorAll('[data-hub-go]').forEach(tile=>tile.addEventListener('click',e=>{const tab=document.querySelector('[data-hub-tab="'+tile.dataset.hubGo+'"]');if(!tab)return;e.preventDefault();tab.click();
const hash=tile.hash&&document.querySelector(tile.hash);(hash||tab).scrollIntoView({behavior:'smooth',block:'start'});}));
</script>
<script>
// The app's customer actions on the website: order again (into Fulla's basket), rate a delivered order, stop following a shop, invite a friend.
(()=>{
const csrf=@json(csrf_token());
const send=async(url,method='GET',body=null)=>{const r=await fetch(url,{method,credentials:'same-origin',headers:{Accept:'application/json','Content-Type':'application/json','X-CSRF-TOKEN':csrf},body:body?JSON.stringify(body):null});
let data={};try{data=await r.json();}catch(_){}if(!r.ok)throw new Error(data.message||(r.status===419?@json(__('انتهت الجلسة. حدّث الصفحة.')):@json(__('صار خطأ، جرّب كمان مرة.'))));return data;};
document.querySelectorAll('[data-reorder]').forEach(btn=>btn.addEventListener('click',async()=>{
  const msg=btn.closest('[data-order]')?.querySelector('[data-order-msg]');btn.disabled=true;if(msg)msg.textContent=@json(__('عم نجهّز السلة…'));
  try{const d=await send(btn.dataset.reorder);
    if(!d.lines?.length){if(msg)msg.textContent=@json(__('الأصناف هاي مش متوفرة هلّق.'));btn.disabled=false;return;}
    const lines=d.lines.map(l=>({...l,shop:{id:d.shop.id,name:d.shop.name,type:d.shop.type}}));
    try{sessionStorage.setItem('ozFullaAdd',JSON.stringify({lines,skipped:d.skipped||[],at:Date.now()}));}catch(_){}
    location.href=d.shop.web_url;
  }catch(e){if(msg)msg.textContent=e.message;btn.disabled=false;}}));
document.querySelectorAll('[data-review]').forEach(form=>form.addEventListener('submit',async e=>{e.preventDefault();
  const msg=form.querySelector('.order-msg'),button=form.querySelector('button');const rating=Number(new FormData(form).get('rating')||0);
  if(!rating){msg.textContent=@json(__('اختار عدد النجوم أولاً.'));return;}
  button.disabled=true;msg.textContent='';
  try{const d=await send(form.dataset.review,'POST',{rating,comment:form.comment.value.trim()||null});
    const done=document.createElement('span');done.className='order-rated';done.textContent=@json(__('قيّمته')).concat(' ','★'.repeat(rating));
    form.closest('[data-order]').querySelector('.shop-order-actions').append(done);form.replaceWith(Object.assign(document.createElement('p'),{className:'order-msg',textContent:d.message||''}));
  }catch(err){msg.textContent=err.message;button.disabled=false;}}));
document.querySelectorAll('[data-unfollow]').forEach(btn=>btn.addEventListener('click',async()=>{btn.disabled=true;
  try{const d=await send(btn.dataset.unfollow,'POST',{follow:false});const card=btn.closest('article');card.querySelector('p').textContent=d.message||'';btn.remove();card.classList.add('is-cancelled');}
  catch(e){btn.disabled=false;btn.textContent=e.message;}}));
const link=document.querySelector('[data-invite-link]'),inviteMsg=document.querySelector('[data-invite-msg]');
document.querySelector('[data-invite-copy]')?.addEventListener('click',async()=>{try{await navigator.clipboard.writeText(link.value);}catch(_){link.select();try{document.execCommand('copy');}catch(__){}}
  inviteMsg.textContent=@json(__('نسخنا الرابط ✅'));});
document.querySelector('[data-invite-share]')?.addEventListener('click',async e=>{const text=e.currentTarget.dataset.shareText;
  if(navigator.share){try{await navigator.share({text,url:link.value});}catch(_){}}else{location.href='https://wa.me/?text='+encodeURIComponent(text+' '+link.value);}});
})();
</script>
<script>window.OZMAN_COMMUNITY_PUSH={{ \Illuminate\Support\Js::from(['enabled'=>$pushEnabled,'keyUrl'=>route('community.push.key'),'storeUrl'=>route('community.push.store'),'destroyUrl'=>route('community.push.destroy')]) }};</script>
<script src="{{ asset('web-push-client.js') }}?v={{ filemtime(public_path('web-push-client.js')) }}"></script>
<script>{!! file_get_contents(public_path('community-push.js')) !!}</script>
@endsection
