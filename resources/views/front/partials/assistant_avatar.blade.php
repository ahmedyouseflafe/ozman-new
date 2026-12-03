{{-- The assistants' face: Fulla the robot, drawn like the robot in the app (public/fulla-robot.js). She blinks, looks
     around, listens with big eyes, thinks with turning dots and moves her mouth while she talks;
     window.OzmanAvatar.set(state) changes all of them. $free: no round frame (the flying Fulla). --}}
@php($avSize = $size ?? 48)
<span class="oz-av oz-av-robot {{ ($free ?? false) ? 'oz-av-free' : '' }} {{ $class ?? '' }}" data-state="idle" style="--av:{{ $avSize }}px" aria-hidden="true">
    <span class="oz-av-photo"><canvas class="oz-bot" width="{{ $avSize }}" height="{{ (int) round($avSize * 1.2) }}"></canvas></span>
</span>
@once
@viewStyle('front.partials.assistant_avatar')
<script src="{{ asset('fulla-robot.js') }}?v={{ @filemtime(public_path('fulla-robot.js')) }}" defer></script>
<script>
window.OzmanAvatar = window.OzmanAvatar || {
    // idle | listening | thinking | speaking
    set(state) { document.querySelectorAll('.oz-av, .oz-av-stage').forEach((el) => { el.dataset.state = state || 'idle'; }); },
};
</script>
@endonce
