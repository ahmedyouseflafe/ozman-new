{{-- One piece in a furniture catalogue. Needs $piece (see furniture_showroom), $t, $money, $measures. --}}
<article class="sr-card" data-room="{{ $piece['room'] }}">
    <button class="sr-card-shot" type="button" data-open="{{ $piece['id'] }}" aria-label="{{ $piece['name'] }}">
        @if($piece['image'])<img src="{{ $piece['image'] }}" alt="" loading="lazy">@else<span class="sr-noshot" aria-hidden="true">{{ mb_substr($piece['name'], 0, 1) }}</span>@endif
        @if($piece['model'])<span class="sr-tag"><i class="sr-ico-ar" aria-hidden="true"></i>{{ $t['in3d'] }}</span>@endif
        @if($piece['was'])<span class="sr-tag sr-tag-offer">{{ $t['offer'] }}</span>@endif
    </button>
    <div class="sr-card-body">
        <h3>{{ $piece['name'] }}</h3>
        <p>{{ $measures }}</p>
        <div class="sr-card-foot">
            <strong>{{ $money($piece['price']) }} <small>₪</small>@if($piece['was'])<s>{{ $money($piece['was']) }}</s>@endif</strong>
            <button type="button" class="sr-plus" data-add="{{ $piece['id'] }}" aria-label="{{ $t['add'] }}: {{ $piece['name'] }}">+</button>
        </div>
    </div>
</article>
