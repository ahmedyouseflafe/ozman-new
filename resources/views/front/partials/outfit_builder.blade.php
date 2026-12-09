{{--
    "نسّق طقمك" on a clothing shop's page: its tops, trousers and shoes as three rows to swipe. The middle piece of
    each row is the one picked; sizes and colours are chosen under it, and the whole outfit goes in the page's basket.
    Needs $allProducts and $mediaUrl from the page. Shows nothing unless at least two kinds of piece exist.
--}}
@php
    $outfitWords = [
        'shoes' => '/حذاء|حذا|بوط|صندل|كوتش|سنيكرز|شوز|shoe|boot|sneaker|sandal/iu',
        'bottom' => '/بنطلون|بنطال|جينز|تنورة|شورت|كارجو|pants|jeans|skirt|shorts|trouser/iu',
        'top' => '/قميص|تيشيرت|تي شيرت|بلوزة|هودي|جاكيت|جاكت|كنزة|بلوفر|سويتشيرت|معطف|كبوت|فستان|shirt|hoodie|jacket|sweater|blouse|coat|dress|top/iu',
    ];
    $outfitList = fn ($value) => array_values(is_array($value) ? $value : array_filter(array_map('trim', explode(',', (string) $value))));
    $outfitRows = ['top' => [], 'bottom' => [], 'shoes' => []];
    foreach ($allProducts as $product) {
        $name = $product->localized('name');
        $kind = collect($outfitWords)->search(fn ($re) => preg_match($re, (string) $name));
        if (! $kind) {
            continue;
        }
        $attrs = $product->catalog_attributes ?: [];
        $outfitRows[$kind][] = [
            'id' => $product->id,
            'name' => $name,
            'price' => (float) ($product->discount_price ?: $product->price),
            'image' => $mediaUrl($product->main_image),
            'model' => $product->model_3d ? asset('storage/'.$product->model_3d) : '',
            'sizes' => $outfitList(data_get($attrs, 'sizes', [])),
            'colors' => $outfitList(data_get($attrs, 'colors', [])),
        ];
    }
    $outfitRows = array_filter($outfitRows);
    $outfitLabels = ['top' => __('القطعة الفوقانية'), 'bottom' => __('البنطلون'), 'shoes' => __('الحذاء')];
@endphp
@if(count($outfitRows) >= 2)
<section class="outfit" id="outfit" aria-label="{{ __('نسّق طقمك') }}">
    <header class="section-head">
        <div><small>STYLE IT / OUTFIT BUILDER</small><h2>{{ __('نسّق طقمك') }}</h2></div>
        <p>{{ __('اسحب كل صف لحد ما يعجبك الطقم، اختار المقاسات، وضيفه كامل للسلة بكبسة.') }}</p>
    </header>
    <div class="outfit-stage">
        <div class="outfit-rows">
            @foreach($outfitRows as $kind => $pieces)
                <div class="outfit-row" data-row="{{ $kind }}">
                    <div class="outfit-row-head">
                        <strong>{{ $outfitLabels[$kind] }}</strong>
                        <span class="outfit-count"><b>1</b>/{{ count($pieces) }}</span>
                        <button type="button" class="outfit-skip" data-on="{{ __('بدونها') }}" data-off="{{ __('رجّعها') }}">{{ __('بدونها') }}</button>
                    </div>
                    <div class="outfit-track-wrap">
                        <button type="button" class="outfit-arrow prev" aria-label="{{ __('السابق') }}"><i class="ti ti-chevron-right"></i></button>
                        <div class="outfit-track" tabindex="0">
                            @foreach($pieces as $i => $piece)
                                <button type="button" class="outfit-piece" data-index="{{ $i }}" data-piece='@json($piece)' aria-label="{{ $piece['name'] }}">
                                    <img src="{{ $piece['image'] }}" alt="{{ $piece['name'] }}" loading="lazy">
                                </button>
                            @endforeach
                        </div>
                        <button type="button" class="outfit-arrow next" aria-label="{{ __('التالي') }}"><i class="ti ti-chevron-left"></i></button>
                    </div>
                    <div class="outfit-info">
                        <div class="outfit-name"><span></span><strong></strong></div>
                        <div class="outfit-opts"></div>
                    </div>
                </div>
            @endforeach
        </div>
        <aside class="outfit-summary">
            <small>YOUR LOOK</small>
            <ul class="outfit-list"></ul>
            <div class="outfit-total"><span>{{ __('مجموع الطقم') }}</span><strong>0.00 ₪</strong></div>
            <button type="button" class="outfit-shuffle"><i class="ti ti-dice-5"></i> {{ __('فاجئني') }}</button>
            <button type="button" class="outfit-add"><i class="ti ti-shopping-bag-plus"></i> <span>{{ __('أضف الطقم للسلة') }}</span></button>
            <p class="outfit-msg" role="status" aria-live="polite"></p>
        </aside>
    </div>
</section>
<style>
.outfit{padding:70px 5vw 40px}
.outfit-stage{display:grid;grid-template-columns:minmax(0,1fr) 300px;gap:28px;align-items:start}
.outfit-stage>*,.outfit-row,.outfit-track-wrap{min-width:0}
.outfit-rows{display:grid;grid-template-columns:minmax(0,1fr);gap:18px;padding:22px;border:1px solid var(--line);border-radius:30px;background:radial-gradient(ellipse at 50% 40%,#d6ff3814,transparent 60%),#17171a}
.outfit-row-head{display:flex;align-items:center;gap:10px;margin-bottom:6px}
.outfit-row-head strong{font-size:15px}.outfit-count{color:var(--muted);font-size:12px}
.outfit-skip{margin-inline-start:auto;border:1px solid var(--line);background:none;color:var(--muted);border-radius:99px;padding:4px 12px;font-size:12px}
.outfit-row.skipped .outfit-track{opacity:.25;pointer-events:none}.outfit-row.skipped .outfit-skip{color:var(--acid);border-color:var(--acid)}
.outfit-track-wrap{position:relative}
.outfit-track{display:flex;gap:14px;overflow-x:auto;scroll-snap-type:x mandatory;scrollbar-width:none;padding:8px calc(50% - 80px);transition:opacity .25s}
.outfit-track::-webkit-scrollbar{display:none}
.outfit-piece{flex:0 0 160px;height:160px;scroll-snap-align:center;border:0;border-radius:24px;background:#f4f5f7;padding:10px;transform:scale(.72);opacity:.45;transition:transform .35s cubic-bezier(.2,.9,.3,1.2),opacity .3s,box-shadow .3s}
.outfit-piece img{width:100%;height:100%;object-fit:contain;pointer-events:none}
.outfit-piece.on{transform:scale(1);opacity:1;box-shadow:0 14px 40px #d6ff3833}
.outfit-arrow{position:absolute;top:50%;translate:0 -50%;z-index:2;width:38px;height:38px;border-radius:50%;border:1px solid var(--line);background:#101011cc;color:var(--bone);display:grid;place-items:center}
.outfit-arrow.prev{inset-inline-start:0}.outfit-arrow.next{inset-inline-end:0}
.outfit-info{margin-top:6px;padding:10px 14px;border:1px solid var(--line);border-radius:16px;background:#101011;transition:border-color .2s}
.outfit-info.missing{border-color:#ffc94d;animation:outfitShake .42s}
@keyframes outfitShake{20%,60%{transform:translateX(-5px)}40%,80%{transform:translateX(5px)}}
.outfit-name{display:flex;justify-content:space-between;gap:10px;font-size:14px}.outfit-name strong{color:var(--acid)}
.outfit-opts{display:flex;flex-wrap:wrap;gap:6px;margin-top:8px}.outfit-opts:empty{display:none}
.outfit-opts button{border:1px solid var(--line);background:#1d1d21;color:var(--bone);border-radius:10px;padding:4px 11px;font-size:12px;font-weight:700}
.outfit-opts button.on{background:var(--acid);border-color:var(--acid);color:#101011}
.outfit-opts .gap{width:8px}
.outfit-summary{position:sticky;top:90px;padding:22px;border:1px solid var(--line);border-radius:26px;background:#17171a;display:grid;gap:12px}
.outfit-summary small{color:var(--acid);letter-spacing:.2em;font-size:11px}
.outfit-list{list-style:none;margin:0;padding:0;display:grid;gap:8px}
.outfit-list li{display:flex;justify-content:space-between;gap:8px;font-size:13px;color:var(--muted)}.outfit-list li b{color:var(--bone);font-weight:600}
.outfit-total{display:flex;justify-content:space-between;align-items:baseline;border-top:1px solid var(--line);padding-top:12px}
.outfit-total strong{font-size:26px;color:var(--acid)}
.outfit-shuffle,.outfit-add{border:0;border-radius:16px;padding:13px;font-weight:800;display:flex;align-items:center;justify-content:center;gap:8px}
.outfit-shuffle{background:#232328;color:var(--bone)}
.outfit-add{background:var(--acid);color:#101011;position:relative;overflow:hidden}
.outfit-add::after{content:"";position:absolute;inset:0;background:linear-gradient(100deg,transparent 30%,#ffffff88 50%,transparent 70%);translate:-120% 0;animation:outfitSweep 3.6s 1.5s infinite}
@keyframes outfitSweep{30%,100%{translate:120% 0}}
.outfit-msg{margin:0;min-height:18px;font-size:12px;color:var(--muted)}
@media (max-width:860px){.outfit-stage{grid-template-columns:minmax(0,1fr)}.outfit-rows{padding:16px 12px}.outfit-summary{position:static}.outfit-arrow{display:none}.outfit-piece{flex-basis:130px;height:130px}.outfit-track{padding-inline:calc(50% - 65px)}}
@media (prefers-reduced-motion:reduce){.outfit-piece,.outfit-add::after{transition:none;animation:none}}
</style>
<script>
(() => {
    const root = document.getElementById('outfit');
    if (!root) return;
    const money = (v) => Number(v || 0).toFixed(2) + ' ₪';
    const still = matchMedia('(prefers-reduced-motion: reduce)').matches;
    const swatch = {'أسود':'#15171a','ابيض':'#f4f5f7','أبيض':'#f4f5f7','كحلي':'#1c2b4a','أزرق':'#2e6be6','ازرق':'#2e6be6','أحمر':'#e0413f','أخضر':'#2e9e5b','زيتي':'#5c6e50','بني':'#7a4e2d','بيج':'#d9c3a0','رمادي':'#8c9399','وردي':'#f29bb8','زهري':'#f29bb8'};
    const rows = [...root.querySelectorAll('.outfit-row')].map((el) => ({
        el,
        kind: el.dataset.row,
        track: el.querySelector('.outfit-track'),
        pieces: [...el.querySelectorAll('.outfit-piece')].map((b) => ({ button: b, data: JSON.parse(b.dataset.piece) })),
        at: 0, size: '', color: '', skipped: false,
    }));
    const current = (row) => (row.skipped ? null : row.pieces[row.at]);

    const center = (row) => {
        const box = row.track.getBoundingClientRect(), mid = box.left + box.width / 2;
        let best = 0, dist = Infinity;
        row.pieces.forEach((p, i) => { const r = p.button.getBoundingClientRect(), d = Math.abs(r.left + r.width / 2 - mid); if (d < dist) { dist = d; best = i; } });
        return best;
    };
    const goTo = (row, i, smooth = true) => {
        const p = row.pieces[i]; if (!p) return;
        const box = row.track.getBoundingClientRect(), r = p.button.getBoundingClientRect();
        row.track.scrollBy({ left: r.left + r.width / 2 - (box.left + box.width / 2), behavior: smooth && !still ? 'smooth' : 'auto' });
    };
    const options = (row) => {
        const wrap = row.el.querySelector('.outfit-opts'), piece = current(row);
        wrap.innerHTML = '';
        if (!piece) return;
        const { sizes, colors } = piece.data;
        if (!sizes.includes(row.size)) row.size = sizes.length === 1 ? sizes[0] : '';
        if (!colors.includes(row.color)) row.color = colors.length === 1 ? colors[0] : '';
        const chip = (value, kind) => {
            const b = document.createElement('button');
            b.type = 'button';
            b.className = row[kind] === value ? 'on' : '';
            if (kind === 'color' && swatch[value]) { b.title = value; b.style.cssText = `width:24px;height:24px;padding:0;border-radius:50%;background:${swatch[value]};outline:${row.color === value ? '2px solid var(--acid)' : 'none'};outline-offset:2px`; }
            else b.textContent = value;
            b.onclick = () => { row[kind] = value; row.el.querySelector('.outfit-info').classList.remove('missing'); options(row); };
            wrap.append(b);
        };
        sizes.forEach((s) => chip(s, 'size'));
        if (sizes.length && colors.length) wrap.append(Object.assign(document.createElement('span'), { className: 'gap' }));
        colors.forEach((c) => chip(c, 'color'));
    };
    const paint = () => {
        let total = 0;
        const list = root.querySelector('.outfit-list');
        list.innerHTML = '';
        rows.forEach((row) => {
            row.pieces.forEach((p, i) => p.button.classList.toggle('on', i === row.at));
            row.el.querySelector('.outfit-count b').textContent = row.at + 1;
            const piece = current(row), info = row.el.querySelector('.outfit-name');
            info.firstElementChild.textContent = piece ? piece.data.name : '—';
            info.lastElementChild.textContent = piece ? money(piece.data.price) : '';
            if (piece) {
                total += piece.data.price;
                const li = document.createElement('li');
                li.innerHTML = '<b></b><span></span>';
                li.firstChild.textContent = piece.data.name;
                li.lastChild.textContent = money(piece.data.price);
                list.append(li);
            }
        });
        const out = root.querySelector('.outfit-total strong');
        if (window.gsap && !still) {
            const from = { v: parseFloat(out.textContent) || 0 };
            gsap.to(from, { v: total, duration: .5, ease: 'power2.out', onUpdate: () => (out.textContent = money(from.v)) });
        } else out.textContent = money(total);
        root.querySelector('.outfit-add span').textContent = @json(__('أضف الطقم للسلة')) + ' (' + rows.filter(current).length + ')';
    };

    rows.forEach((row) => {
        let timer;
        row.track.addEventListener('scroll', () => {
            clearTimeout(timer);
            timer = setTimeout(() => { const i = center(row); if (i !== row.at) { row.at = i; options(row); paint(); } }, 90);
        }, { passive: true });
        row.pieces.forEach((p, i) => (p.button.onclick = () => goTo(row, i)));
        row.el.querySelector('.prev').onclick = () => goTo(row, Math.max(0, row.at - 1));
        row.el.querySelector('.next').onclick = () => goTo(row, Math.min(row.pieces.length - 1, row.at + 1));
        const skip = row.el.querySelector('.outfit-skip');
        skip.onclick = () => {
            row.skipped = !row.skipped;
            row.el.classList.toggle('skipped', row.skipped);
            skip.textContent = row.skipped ? skip.dataset.off : skip.dataset.on;
            options(row); paint();
        };
        options(row);
        // Start with the first piece in the middle, whatever the page's direction and width.
        requestAnimationFrame(() => goTo(row, 0, false));
    });
    root.querySelector('.outfit-shuffle').onclick = () => rows.forEach((row) => {
        if (row.skipped || row.pieces.length < 2) return;
        let next = Math.floor(Math.random() * row.pieces.length);
        if (next === row.at) next = (next + 1) % row.pieces.length;
        goTo(row, next);
    });
    const msg = root.querySelector('.outfit-msg');
    root.querySelector('.outfit-add').onclick = async () => {
        for (const row of rows) {
            const piece = current(row);
            if (!piece) continue;
            const missing = piece.data.sizes.length && !row.size ? @json(__('اختار مقاس «:name»')) : piece.data.colors.length && !row.color ? @json(__('اختار لون «:name»')) : '';
            if (missing) {
                const info = row.el.querySelector('.outfit-info');
                info.classList.remove('missing'); void info.offsetWidth; info.classList.add('missing');
                info.scrollIntoView({ behavior: still ? 'auto' : 'smooth', block: 'center' });
                msg.textContent = missing.replace(':name', piece.data.name);
                return;
            }
        }
        const picked = rows.filter(current);
        if (!picked.length || !window.OzClothingCart) return;
        for (const row of picked) {
            const p = current(row);
            // Each piece flies into the bag in turn (motion.js), then lands in the basket.
            window.OzMotion?.fly?.(p.button.querySelector('img'), document.getElementById('bag'));
            window.OzClothingCart.add({ ...p.data, size: row.size, color: row.color });
            await new Promise((r) => setTimeout(r, still ? 0 : 260));
        }
        msg.textContent = @json(__('الطقم صار بالسلة ✨'));
    };
    paint();
})();
</script>
@endif
