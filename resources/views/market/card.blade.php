<article class="market-card">
    <a href="{{ $listing->url() }}" class="market-card-media">
        @if($cover = $listing->coverUrl())<img src="{{ $cover }}" alt="{{ $listing->title }}" loading="lazy" decoding="async">@else<span class="market-noimg" aria-hidden="true">🛍</span>@endif
        <span class="market-badge">{{ $listing->conditionLabel() }}</span>
        @if($listing->isAuction() && $listing->auction)<span class="market-badge is-auction">🔨 {{ $listing->auction->isOpen() ? __('مزاد · بيسكّر :time', ['time' => $listing->auction->ends_at->diffForHumans(null, true)]) : __('مزاد سكّر') }}</span>@endif
    </a>
    <div class="market-card-body">
        <strong class="market-price">{{ $listing->formattedPrice() }}</strong>
        <h3><a href="{{ $listing->url() }}">{{ $listing->title }}</a></h3>
        <p>{{ $listing->city }} · {{ $listing->categoryLabel() }}</p>
    </div>
</article>
