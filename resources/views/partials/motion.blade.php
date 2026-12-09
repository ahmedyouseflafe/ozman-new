{{-- Ozman motion (GSAP + Lenis), shared by the storefronts and the free market. See public/motion.js. --}}
@php
    $ozMotion = fn (string $file) => asset($file).'?v='.@filemtime(public_path($file));
@endphp
<link rel="stylesheet" href="{{ $ozMotion('motion.css') }}">
<script src="{{ $ozMotion('vendor/gsap/gsap.min.js') }}" defer></script>
<script src="{{ $ozMotion('vendor/gsap/ScrollTrigger.min.js') }}" defer></script>
<script src="{{ $ozMotion('vendor/gsap/SplitText.min.js') }}" defer></script>
<script src="{{ $ozMotion('vendor/lenis/lenis.min.js') }}" defer></script>
<script src="{{ $ozMotion('motion.js') }}" defer></script>
