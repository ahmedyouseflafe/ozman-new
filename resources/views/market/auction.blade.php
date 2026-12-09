{{-- The auction box on a listing's page. $auction is AuctionService::present() for this visitor. --}}
@php($me = $auction['mine'])
<section class="panel market-auction" aria-label="{{ __('المزاد') }}" data-ends="{{ $auction['ends_at'] }}">
    <div class="auction-head">
        <span class="auction-status is-{{ $auction['open'] ? 'live' : 'closed' }}">🔨 {{ $auction['status_label'] }}</span>
        @if($auction['open'])<span class="auction-timer" data-countdown>{{ __('بيسكّر :time', ['time' => \Illuminate\Support\Carbon::parse($auction['ends_at'])->diffForHumans()]) }}</span>@endif
    </div>
    <div class="auction-price">
        <small>{{ $auction['current_price'] === null ? __('سعر البداية') : ($auction['open'] ? __('أعلى سعر هلقيت') : __('السعر النهائي')) }}</small>
        <strong>{{ \App\Models\Auction::money($auction['final_price'] ?? $auction['current_price'] ?? $auction['start_price']) }}</strong>
        <span>{{ trans_choice('{0} لسا ما في مزايدات|{1} مزايدة وحدة|[2,*] :count مزايدات', $auction['bids_count'], ['count' => $auction['bids_count']]) }} · {{ __('أقل زيادة :inc', ['inc' => \App\Models\Auction::money($auction['min_increment'])]) }}</span>
    </div>

    @if($me['seller'])
        <p class="market-lead">{{ __('هذا مزادك. بيوصلك إيميل لما يسكّر وبيفتحلك طلب مع اللي ربح.') }}</p>
        @if($me['can_cancel'])<form method="post" action="{{ route('market.auction.cancel', $listing) }}" onsubmit="return confirm('{{ __('إلغاء المزاد؟ التأمينات بترجع لأصحابها.') }}')">@csrf<button class="text-link danger" type="submit">{{ __('إلغاء المزاد') }}</button></form>@endif
    @elseif($me['won'])
        <p class="notice success">{{ __('ربحت المزاد 🎉 لقيت الطلب بـ"طلباتي". التأمين برجعلك لما البائع يأكد إنه البيع تم.') }}</p>
    @elseif($auction['open'])
        @auth
            @if($me['joined'])
                @if($me['leading'])<p class="notice success">👑 {{ __('إنت صاحب أعلى سعر هلقيت.') }}</p>@endif
                @if($me['can_bid'])
                <form class="auction-bid stack" method="post" action="{{ route('market.auction.bid', $listing) }}">@csrf
                    <label>{{ __('مزايدتك (₪)') }}<input name="amount" type="number" step="0.5" min="{{ $auction['next_minimum'] }}" value="{{ old('amount', $auction['next_minimum']) }}" inputmode="decimal" required></label>
                    <div class="auction-quick">@foreach([1, 2, 5] as $times)<button type="button" class="chip" data-bid="{{ $auction['next_minimum'] + $auction['min_increment'] * ($times - 1) }}">{{ \App\Models\Auction::money($auction['next_minimum'] + $auction['min_increment'] * ($times - 1)) }}</button>@endforeach</div>
                    <button class="button" type="submit">🔨 {{ __('زايد') }}</button>
                </form>
                @endif
                <div class="auction-deposit"><p>{{ __('محجوزلك تأمين :deposit من رصيدك.', ['deposit' => \App\Models\Auction::money($auction['deposit'])]) }}
                    </p>@if($me['can_leave'])<form method="post" action="{{ route('market.auction.leave', $listing) }}">@csrf<button class="text-link" type="submit">{{ __('اطلع من المزاد ورجّع التأمين') }}</button></form>@endif</div>
            @elseif($me['can_join'])
                <div class="auction-join stack">
                    <p>{{ __('عشان تزايد بينحجز تأمين :deposit من رصيدك، وبيرجعلك كامل إذا ما ربحت.', ['deposit' => \App\Models\Auction::money($auction['deposit'])]) }}</p>
                    <p class="market-meta">{{ __('رصيدك المتاح: :available', ['available' => \App\Models\Auction::money($me['available'])]) }}</p>
                    @if(($me['available'] ?? 0) + 0.0001 >= $auction['deposit'])
                        <form method="post" action="{{ route('market.auction.join', $listing) }}">@csrf<button class="button" type="submit">{{ __('ادخل المزاد (حجز :deposit)', ['deposit' => \App\Models\Auction::money($auction['deposit'])]) }}</button></form>
                    @else
                        <a class="button" href="{{ route('market.wallet') }}">💰 {{ __('اشحن رصيدك عشان تدخل المزاد') }}</a>
                    @endif
                </div>
            @else
                <p class="quiet-empty">{{ __('المزاد لحسابات العملاء والمروّجين.') }}</p>
            @endif
        @else
            <div class="auction-join"><p>{{ __('سجّل دخول عشان تزايد.') }}</p><a class="button" href="{{ route('community.login', ['return' => parse_url($listing->url(), PHP_URL_PATH)]) }}">{{ __('دخول / حساب جديد') }}</a></div>
        @endauth
    @endif

    @if(count($auction['bids']))
    <ol class="auction-bids" aria-label="{{ __('آخر المزايدات') }}">
        @foreach($auction['bids'] as $bid)<li @class(['is-mine' => $bid['mine']])><b>{{ \App\Models\Auction::money($bid['amount']) }}</b><span>{{ $bid['name'] }}</span><time datetime="{{ $bid['at'] }}">{{ \Illuminate\Support\Carbon::parse($bid['at'])->diffForHumans() }}</time></li>@endforeach
    </ol>
    @endif
</section>
