{{--
    The top of the "home" look: the shop room by room. Each room is one photo with a dot on every piece in it; a press
    on a dot shows the piece and its price, and one button takes the whole room. Needs $homeRooms (from
    ShopTemplates::rooms), $byId (the page's pieces by id), $title, $tagline, $money, $media, $shop, $locale.
--}}
@php
    $h = match ($locale) {
        'he' => ['rooms' => 'החדרים', 'take' => 'קחו את כל החדר', 'pieces' => ':n פריטים', 'total' => 'כל החדר', 'details' => 'פרטים', 'add' => 'לסל', 'taken' => 'החדר נוסף לסל', 'tap' => 'לחצו על הנקודות', 'room' => 'חדר'],
        'en' => ['rooms' => 'Rooms', 'take' => 'Take the whole room', 'pieces' => ':n pieces', 'total' => 'The whole room', 'details' => 'Details', 'add' => 'Add', 'taken' => 'The room is in your basket', 'tap' => 'Tap the dots', 'room' => 'Room'],
        default => ['rooms' => 'الغرف', 'take' => 'خد الغرفة كاملة', 'pieces' => ':n قطع', 'total' => 'الغرفة كاملة', 'details' => 'التفاصيل', 'add' => 'ضيفها', 'taken' => 'الغرفة انضافت للسلة', 'tap' => 'اكبس النقاط عالصورة', 'room' => 'غرفة'],
    };
    $home = $homeRooms->map(function ($room) use ($byId, $media) {
        $spots = $room['spots']->map(fn ($spot) => ['piece' => $byId[$spot['product']->id] ?? null, 'x' => $spot['x'], 'y' => $spot['y']])->filter(fn ($spot) => $spot['piece'])->values();

        return ['name' => $room['name'], 'image' => $media($room['image']), 'spots' => $spots, 'total' => $spots->sum(fn ($spot) => $spot['piece']['price'])];
    })->filter(fn ($room) => $room['spots']->isNotEmpty())->values();
@endphp
<section class="hm-hero">
    <img class="hm-hero-photo" src="{{ $home[0]['image'] }}" alt="" fetchpriority="high">
    <div class="hm-hero-words">
        <p class="sr-kicker">{{ $shop->city ?: $shop->name }}</p>
        <h1><span>{{ $title[0] }}</span>@if($title[1] !== '')<span>{{ $title[1] }}</span>@endif</h1>
        <p class="sr-lead">{{ $look['tagline'] ?? match ($locale) { 'he' => 'בחרו חדר, לחצו על כל פריט שאהבתם, או קחו את החדר כולו.', 'en' => 'Pick a room, tap any piece you like, or take the whole room.', default => 'اختار غرفة، اكبس على أي قطعة عجبتك، أو خد الغرفة كاملة.' } }}</p>
        <nav class="hm-jump" aria-label="{{ $h['rooms'] }}">
            @foreach($home as $i => $room)<a href="#hmRoom{{ $i }}"><b>{{ str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT) }}</b>{{ $room['name'] }}</a>@endforeach
        </nav>
    </div>
</section>

@foreach($home as $i => $room)
    <section @class(['hm-room', 'hm-flip' => $i % 2 === 1]) id="hmRoom{{ $i }}" data-say-taken="{{ $h['taken'] }}" data-say-add="{{ $h['add'] }}" data-say-details="{{ $h['details'] }}">
        <header class="hm-room-head">
            <span class="hm-no" aria-hidden="true">{{ str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT) }}</span>
            <h2>{{ $room['name'] }}</h2>
            <p>{{ str_replace(':n', (string) $room['spots']->count(), $h['pieces']) }} · {{ $h['tap'] }}</p>
        </header>
        <div class="hm-room-body">
            <figure class="hm-photo">
                <img src="{{ $room['image'] }}" alt="{{ $room['name'] }}" loading="{{ $i ? 'lazy' : 'eager' }}">
                @foreach($room['spots'] as $n => $spot)
                    <button class="hm-dot" type="button" data-spot="{{ $spot['piece']['id'] }}" style="--x: {{ $spot['x'] }}%; --y: {{ $spot['y'] }}%" aria-label="{{ $spot['piece']['name'] }}"><i>{{ $n + 1 }}</i></button>
                @endforeach
                <div class="hm-pop" hidden></div>
            </figure>
            <aside class="hm-list">
                <ol>
                    @foreach($room['spots'] as $n => $spot)
                        <li data-row="{{ $spot['piece']['id'] }}">
                            <button class="hm-row" type="button" data-open="{{ $spot['piece']['id'] }}">
                                <i>{{ $n + 1 }}</i>
                                @if($spot['piece']['image'])<img src="{{ $spot['piece']['image'] }}" alt="" loading="lazy">@else<span class="sr-noshot" aria-hidden="true">{{ mb_substr($spot['piece']['name'], 0, 1) }}</span>@endif
                                <span><b>{{ $spot['piece']['name'] }}</b><small>{{ $money($spot['piece']['price']) }} ₪@if($spot['piece']['was'])<s>{{ $money($spot['piece']['was']) }}</s>@endif</small></span>
                            </button>
                            <button type="button" class="sr-plus" data-add="{{ $spot['piece']['id'] }}" aria-label="{{ $h['add'] }}: {{ $spot['piece']['name'] }}">+</button>
                        </li>
                    @endforeach
                </ol>
                <div class="hm-take">
                    <p><span>{{ $h['total'] }}</span><b>{{ $money($room['total']) }} <small>₪</small></b></p>
                    <button class="sr-btn" type="button" data-take="{{ $room['spots']->pluck('piece.id')->implode(',') }}">{{ $h['take'] }}</button>
                </div>
            </aside>
        </div>
    </section>
@endforeach
