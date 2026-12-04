<!doctype html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
    <title>{{ __('فلة بتتعلم') }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700;800;900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@tabler/icons-webfont@2.47.0/tabler-icons.min.css">
    @viewStyle('admin.fulla_learning.index')
</head>
<body>
@include('admin.includes.sidebar')
@php
    $kinds = ['synonym' => __('كلمة بكلمة'), 'rule' => __('قاعدة'), 'faq' => __('سؤال وجواب')];
    $sources = ['auto' => __('تعلّمتها لحالها'), 'ai' => __('اقتراح من مراجعة الليل'), 'admin' => __('علّمتها إنت')];
@endphp
<main class="learn-page">
    <section class="hero">
        <div>
            <span class="eyebrow">{{ __('فُلّة بتتعلم') }}</span>
            <h1>{{ __('شو تعلّمت فُلّة من محادثاتها') }}</h1>
            <p>{{ __('كل ليلة بتراجع شو صار: الكلمات اللي ما لقت فيها إشي وبعدين لقتها، 👎 من الزباين، لما صحّحوها، والأسئلة اللي ما عرفت تجاوبها. الكلمات بتتعلمها لحالها، والقواعد والأجوبة بتستنى موافقتك.') }}</p>
        </div>
        <div class="hero-actions">
            <form method="get" class="toggle" role="group" aria-label="{{ __('الفترة') }}">
                <button name="days" value="7" class="{{ $days === 7 ? 'on' : '' }}">{{ __('آخر 7 أيام') }}</button>
                <button name="days" value="30" class="{{ $days === 30 ? 'on' : '' }}">{{ __('آخر 30 يوم') }}</button>
            </form>
            <form method="post" action="{{ route('fulla-learning.run') }}">@csrf
                <button class="btn primary" type="submit"><i class="ti ti-sparkles"></i> {{ __('خليها تتعلم هلقيت') }}</button>
            </form>
        </div>
    </section>

    @if(session('status'))<div class="flash ok"><i class="ti ti-check"></i> {{ session('status') }}</div>@endif
    @if($errors->any())<div class="flash bad"><i class="ti ti-alert-circle"></i> {{ $errors->first() }}</div>@endif

    <section class="stats">
        <div class="stat"><small>{{ __('ردود') }}</small><b>{{ number_format($metrics['replies']) }}</b><span>{{ __(':n محادثة', ['n' => number_format($metrics['chats'])]) }}</span></div>
        <div class="stat {{ $metrics['happy'] !== null && $metrics['happy'] < 70 ? 'warn' : '' }}"><small>{{ __('رضا الزباين') }}</small><b>{{ $metrics['happy'] !== null ? $metrics['happy'].'%' : '—' }}</b><span>👍 {{ $metrics['up'] }} · 👎 {{ $metrics['down'] }}</span></div>
        <div class="stat"><small>{{ __('بحث ما لقى إشي') }}</small><b>{{ number_format($metrics['misses']) }}</b><span>{{ __('رجعت لقته بكلمة ثانية: :n', ['n' => $metrics['found_after_miss']]) }}</span></div>
        <div class="stat"><small>{{ __('صحّحوها') }}</small><b>{{ number_format($metrics['corrections']) }}</b><span>{{ __('ما عرفت تجاوب: :n', ['n' => $metrics['gaps']]) }}</span></div>
        <div class="stat good"><small>{{ __('دروس شغّالة') }}</small><b>{{ number_format($metrics['lessons_active']) }}</b><span>{{ __('بتستنى موافقتك: :n', ['n' => $metrics['lessons_waiting']]) }}</span></div>
    </section>

    <section class="panel" id="waiting">
        <h2><i class="ti ti-hourglass"></i> {{ __('بتستنى موافقتك') }}</h2>
        @forelse($waiting as $lesson)
            <article class="lesson">
                <header><span class="tag {{ $lesson->kind }}">{{ $kinds[$lesson->kind] }}</span><small>{{ $sources[$lesson->source] ?? '' }} · {{ trans_choice('{1} مرة|[2,*] :count مرات', $lesson->seen, ['count' => $lesson->seen]) }}</small></header>
                @if($lesson->why)<p class="why">{{ $lesson->why }}</p>@endif
                <form method="post" action="{{ route('fulla-learning.update', $lesson) }}" class="edit">@csrf @method('PATCH')
                    @if($lesson->kind === 'synonym')
                        <div class="pair"><input dir="auto" name="trigger" value="{{ $lesson->trigger }}" maxlength="160" aria-label="{{ __('لما حدا يكتب') }}"><i class="ti ti-arrow-left"></i><input dir="auto" name="body" value="{{ $lesson->body }}" maxlength="600" aria-label="{{ __('دوّري كمان على') }}"></div>
                    @elseif($lesson->kind === 'faq')
                        <label>{{ __('السؤال') }}<input dir="auto" name="trigger" value="{{ $lesson->trigger }}" maxlength="160"></label>
                        <label>{{ __('الجواب (إنت بتكتبه، فُلّة بتحكيه زي ما هو)') }}<textarea dir="auto" name="body" rows="2" maxlength="600" placeholder="{{ __('اكتب الجواب الصحيح…') }}">{{ $lesson->body }}</textarea></label>
                    @else
                        <label>{{ __('القاعدة') }}<textarea dir="auto" name="body" rows="2" maxlength="600">{{ $lesson->body }}</textarea></label>
                    @endif
                    <div class="actions">
                        <button class="btn primary" name="status" value="active"><i class="ti ti-check"></i> {{ __('وافق') }}</button>
                        <button class="btn ghost" name="status" value="rejected"><i class="ti ti-x"></i> {{ __('ارفض') }}</button>
                    </div>
                </form>
            </article>
        @empty
            <p class="empty">{{ __('ما في إشي بيستنى هلقيت 👌') }}</p>
        @endforelse
    </section>

    <div class="cols">
        <section class="panel">
            <h2><i class="ti ti-mood-sad"></i> {{ __('آخر 👎 من الزباين') }}</h2>
            @forelse($unhappy as $row)
                <div class="moment"><p class="q">{{ \Illuminate\Support\Str::limit($row['question'] ?: '—', 160) }}</p><p class="a">{{ \Illuminate\Support\Str::limit($row['answer'], 260) }}</p></div>
            @empty
                <p class="empty">{{ __('ولا 👎 بهالفترة.') }}</p>
            @endforelse
        </section>
        <section class="panel">
            <h2><i class="ti ti-help-circle"></i> {{ __('أسئلة ما عرفت تجاوبها') }}</h2>
            @forelse($gaps as $gap)
                <div class="moment"><p class="q">{{ $gap->text }}</p>@if($gap->detail)<p class="a">{{ $gap->detail }}</p>@endif</div>
            @empty
                <p class="empty">{{ __('ما في أسئلة ضايعة بهالفترة.') }}</p>
            @endforelse
            <h2 class="sub"><i class="ti ti-zoom-question"></i> {{ __('دوّرت عليه وما لقته') }}</h2>
            @forelse($missed as $row)
                <div class="miss"><b>{{ $row->shown ?: $row->term }}</b><span>{{ $row->searches }}</span></div>
            @empty
                <p class="empty">{{ __('كل إشي انبحث عنه انلقى.') }}</p>
            @endforelse
        </section>
    </div>

    <section class="panel">
        <h2><i class="ti ti-school"></i> {{ __('علّمها إنت') }}</h2>
        <form method="post" action="{{ route('fulla-learning.store') }}" class="teach" id="teach">@csrf
            <select name="kind" aria-label="{{ __('النوع') }}">
                <option value="faq">{{ __('سؤال وجواب') }}</option>
                <option value="rule">{{ __('قاعدة') }}</option>
                <option value="synonym">{{ __('كلمة بكلمة (للبحث)') }}</option>
            </select>
            <input dir="auto" name="trigger" maxlength="160" placeholder="{{ __('السؤال، أو الكلمة اللي بيكتبوها') }}" aria-label="{{ __('السؤال أو الكلمة') }}">
            <input dir="auto" name="body" maxlength="600" required placeholder="{{ __('الجواب، القاعدة، أو الكلمة اللي تدوّر عليها') }}" aria-label="{{ __('الجواب أو القاعدة') }}">
            <button class="btn primary" type="submit"><i class="ti ti-plus"></i> {{ __('علّمها') }}</button>
        </form>
    </section>

    <section class="panel">
        <h2><i class="ti ti-bulb"></i> {{ __('اللي بتعرفه هلقيت') }}</h2>
        @if($active->isEmpty())
            <p class="empty">{{ __('لسا ما تعلّمت إشي. بعد كم يوم محادثات رح يبين هون.') }}</p>
        @endif
        @foreach(['faq', 'rule', 'synonym'] as $kind)
            @if($active->has($kind))
            <h3>{{ $kinds[$kind] }} <small>{{ $active[$kind]->count() }}</small></h3>
            <div class="known">
                @foreach($active[$kind] as $lesson)
                    <div class="known-row">
                        <div>
                            @if($kind === 'synonym')<b>{{ $lesson->trigger }}</b> <i class="ti ti-arrow-left"></i> <b>{{ $lesson->body }}</b>
                            @elseif($kind === 'faq')<b>{{ $lesson->trigger }}</b><p>{{ $lesson->body }}</p>
                            @else<p>{{ $lesson->body }}</p>@endif
                            <small>{{ $sources[$lesson->source] ?? '' }}</small>
                        </div>
                        <div class="row-actions">
                            <form method="post" action="{{ route('fulla-learning.update', $lesson) }}">@csrf @method('PATCH')
                                <button class="icon" name="status" value="rejected" title="{{ __('وقّفه') }}" aria-label="{{ __('وقّفه') }}"><i class="ti ti-player-pause"></i></button>
                            </form>
                            <form method="post" action="{{ route('fulla-learning.destroy', $lesson) }}">@csrf @method('DELETE')
                                <button class="icon bad" title="{{ __('امسحه') }}" aria-label="{{ __('امسحه') }}"><i class="ti ti-trash"></i></button>
                            </form>
                        </div>
                    </div>
                @endforeach
            </div>
            @endif
        @endforeach
    </section>
</main>
</body>
</html>
