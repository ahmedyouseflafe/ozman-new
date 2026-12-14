{{-- The customers' shopping assistant: a floating button on storefronts that opens a chat. Signed-in customers only;
     guests get a sign-in link. On a shop's page it answers about that shop first. --}}
@php
    $saShop = isset($shop) && $shop instanceof \App\Models\Shop && $shop->exists ? $shop : null;
    $saLocale = app()->getLocale();
    $saName = \App\Support\AssistantPersona::name();
    $saHello = $saShop
        ? __('أهلاً! أنا :name 🌸 اسألني أي إشي عن :shop', ['name' => $saName, 'shop' => $saShop->name])
        : __('أهلاً! أنا :name 🌸 شو بتدوّر عليه اليوم؟', ['name' => $saName]);
@endphp
@if(config('services.anthropic.customer_assistant.enabled', true) && filled(config('services.anthropic.key')))
<button type="button" class="oz-sa-fab" id="ozSaFab" aria-haspopup="dialog" aria-controls="ozSaPanel">
    @include('front.partials.assistant_avatar', ['size' => 56, 'class' => 'oz-sa-fab-face'])
    <span class="oz-sa-fab-label">{{ $saShop ? __('اسأل :name', ['name' => $saName]) : $saName }}</span>
</button>
<section class="oz-sa" id="ozSaPanel" role="dialog" aria-modal="false" aria-label="{{ __('مساعد التسوّق') }}" dir="{{ $saLocale === 'en' ? 'ltr' : 'rtl' }}" hidden>
    {{-- Phones: a sheet from the bottom; drag (or tap) the grip to make it bigger or smaller. --}}
    <button type="button" class="oz-sa-grip" id="ozSaGrip" aria-label="{{ __('كبّر أو صغّر') }}"><span></span></button>
    <div class="oz-sa-head">
        @include('front.partials.assistant_avatar', ['size' => 42])
        <div><b>{{ $saName }} · {{ $saShop ? __('اسأل عن :shop', ['shop' => $saShop->name]) : __('مساعدة التسوّق') }}</b><small id="ozSaUsage"></small><small class="oz-sa-last" id="ozSaLast"></small></div>
        <button type="button" class="oz-sa-icon oz-sa-bk-btn" id="ozSaBasketBtn" title="{{ __('سلة :name', ['name' => $saName]) }}" aria-label="{{ __('سلة :name', ['name' => $saName]) }}" aria-expanded="false" aria-controls="ozSaBasket">🛒<span id="ozSaBasketCount" hidden></span><i>{{ __('السلة') }}</i></button>
        <button type="button" class="oz-sa-icon" id="ozSaVoice" title="{{ __('اقرأ الردود بصوت') }}" aria-label="{{ __('اقرأ الردود بصوت') }}" aria-pressed="false"><span class="ic">🔈</span><i>{{ __('صوت') }}</i></button>
        <button type="button" class="oz-sa-icon" id="ozSaReset" title="{{ __('محادثة جديدة') }}" aria-label="{{ __('محادثة جديدة') }}">＋<i>{{ __('جديد') }}</i></button>
        <button type="button" class="oz-sa-icon oz-sa-min" id="ozSaMin" title="{{ __('صغّر') }}" aria-label="{{ __('صغّر') }}">⌄<i>{{ __('صغّر') }}</i></button>
        <button type="button" class="oz-sa-icon" id="ozSaClose" title="{{ __('إغلاق') }}" aria-label="{{ __('إغلاق') }}">×<i>{{ __('سكّر') }}</i></button>
    </div>
    @include('front.partials.assistant_stage')
    <div class="oz-sa-basket" id="ozSaBasket" hidden></div>
    <div class="oz-sa-log" id="ozSaLog" aria-live="polite"></div>
    <template id="ozSaFaceBig">@include('front.partials.assistant_avatar', ['size' => 96, 'class' => 'oz-sa-face-big'])</template>
    {{-- The main way to use her: one big button to talk; the text box is for typing instead. --}}
    <button type="button" id="ozSaTalk" class="oz-sa-talkbig" aria-pressed="false" aria-label="{{ __('اكبس واحكي مع :name', ['name' => $saName]) }}" hidden>
        <span class="oz-sa-talk-ic" aria-hidden="true">🎙<span class="oz-sa-waves"><i></i><i></i><i></i><i></i></span></span>
        <span class="oz-sa-talk-t"><b class="t-idle">{{ __('اكبس واحكي مع :name', ['name' => $saName]) }}</b><b class="t-on">{{ __('عم بسمعك… احكي') }}</b><small>{{ __('بتسمعك وبتطلبلك وبتفرجيك وين تكبس') }}</small></span>
    </button>
    <p class="oz-sa-hint" id="ozSaHint" hidden>👇 {{ __('اكبس هون واحكي مع :name، أو اكتبلها تحت', ['name' => $saName]) }}</p>
    <form class="oz-sa-form" id="ozSaForm">
        <input type="text" id="ozSaInput" maxlength="1000" autocomplete="off" placeholder="{{ __('شو بتدوّر عليه؟') }}" aria-label="{{ __('رسالتك') }}">
        <button type="button" id="ozSaMic" class="oz-sa-mic" aria-label="{{ __('احكي بدل ما تكتب') }}" title="{{ __('احكي بدل ما تكتب') }}" hidden>🎤</button>
        <button type="submit" id="ozSaSend" aria-label="{{ __('إرسال') }}">➤</button>
    </form>
</section>
{{-- Fulla flying over the page while you talk to her (🤖): she shows her answers here and flies to the buttons. --}}
<div class="oz-fly" id="ozFly" data-dir="{{ $saLocale === 'en' ? 'ltr' : 'rtl' }}" hidden>
    <button type="button" class="oz-fly-face" id="ozFlyFace" aria-label="{{ __('احكي مع :name', ['name' => $saName]) }}">@include('front.partials.assistant_avatar', ['size' => 72, 'free' => true])<span class="oz-fly-count" id="ozFlyCount" hidden></span></button>
    <div class="oz-fly-bubble" id="ozFlyBubble" dir="{{ $saLocale === 'en' ? 'ltr' : 'rtl' }}" role="status" aria-live="polite"></div>
    <span class="oz-fly-tap" aria-hidden="true">🎙 {{ __('اكبسني واحكي') }}</span>
    <span class="oz-fly-tools">
        <button type="button" class="oz-fly-chat" id="ozFlyChat" aria-label="{{ __('اكتب لـ :name', ['name' => $saName]) }}" title="{{ __('اكتب لـ :name', ['name' => $saName]) }}">💬</button>
        <button type="button" class="oz-fly-stop" id="ozFlyStop" aria-label="{{ __('وقّف الحكي') }}" title="{{ __('وقّف الحكي') }}" hidden>×</button>
    </span>
</div>
<div class="oz-fly-ring" id="ozFlyRing" aria-hidden="true" hidden></div>
@viewStyle('front.partials.shopping_assistant')
<script>{!! file_get_contents(public_path('assistant-voice.js')) !!}</script>
<script>
(() => {
    const fab = document.getElementById('ozSaFab'), panel = document.getElementById('ozSaPanel'), log = document.getElementById('ozSaLog');
    const lastLine = document.getElementById('ozSaLast');
    const form = document.getElementById('ozSaForm'), input = document.getElementById('ozSaInput'), send = document.getElementById('ozSaSend');
    const shopId = @json($saShop?->id);
    const urls = { action: (id, verb) => @json(url('/assistant/actions')) + `/${id}/${verb}`, rate: (id) => @json(url('/assistant/messages')) + `/${id}/rating`, state: @json(route('customer-assistant.state')), send: @json(route('customer-assistant.send')), reset: @json(route('customer-assistant.reset')),
        login: @json(route('community.login', ['return' => '/'.ltrim(request()->path(), '/')])),
        order: (shop, restaurant) => @json(url('/assistant/shops')) + `/${shop}/${restaurant ? 'restaurant-orders' : 'orders'}` };
    const T = { hello: @json($saHello),
        intro: @json(__('احكيلي شو بدك بكلامك، وأنا بلاقيلك من محلات أوزمان. وبقدر أحكيلك وين طلبك وكم نقطة عندك.')),
        login: @json(__('سجّل دخول عشان تحكي مع المساعد')), loginBtn: @json(__('تسجيل الدخول')), typing: @json(__('عم بدوّرلك…')),
        failed: @json(__('صار خطأ، جرّب كمان مرة.')), expired: @json(__('حدّث الصفحة وجرّب كمان مرة.')), off: @json(__('المساعد مش متاح هلقيت.')),
        basket: @json(__('سلة :name', ['name' => $saName])), basketEmpty: @json(__('السلة فاضية. احكيلي شو بدك وأنا بحطه هون.')),
        coachGood: @json(__('برافو 👌')), coachDone: @json(__('خلصنا 🎉 إذا بدك إشي ثاني احكيلي')), coachStuck: @json(__('محتار؟ اكبس على اللي عليه الدائرة 👆')),
        coachStuck2: @json(__('أنا هون. إذا بدك أشرحلك احكيلي أو اكبسني')), coachOther: @json(__('مش هاد 🙂 اللي عليه الدائرة')), coachPaused: @json(__('وقفنا هون. لما ترجع اكبسني ومنكمّل')),
        close: @json(__('سكّر')), addIt: @json(__('أضف للسلة')), openIt: @json(__('افتح الصفحة')), added: @json(__('انضاف ✓')),
        reordered: @json(__('حطيتلك طلبك القديم بالسلة 🧺 راجعه وابعته.')), reorderSkipped: @json(__('(مش متوفر هلّق: :items)')),
        putIn: @json(__('حط بالسلة')), added: @json(__('انضاف للسلة ✅')), sendShop: @json(__('اطلب من هالمحل')), pickup: @json(__('استلام من المحل')),
        delivery: @json(__('توصيل')), address: @json(__('عنوان التوصيل')), needAddress: @json(__('اكتب عنوان التوصيل.')), phone: @json(__('رقم جوالك، عشان المحل يتواصل معك')), needPhone: @json(__('اكتب رقم جوالك عشان نبعت الطلب.')), inPageOrder: @json(__('انضاف لطلبك بهالصفحة. اكبس «طلبك» عشان تراجعه وتبعته.')), sheetHint: @json(__('بدك أزبّطها عنك؟ اكبسني واحكي: «بدون بصل»، «مع كولا»، «خليه دبل»، «ضيفه».')), sending: @json(__('عم ببعت…')),
        sent: @json(__('انبعت طلبك لـ :shop ✅ رقمه :number', ['shop' => '__SHOP__', 'number' => '__NUMBER__'])), payOnPickup: @json(__('الدفع عند الاستلام.')),
        flyHello: @json(__('أهلين! أنا :name 🌸 اكبسني واحكيلي شو بدك', ['name' => $saName])),
        notHere: @json(__('ما لقيت هالزر بهالصفحة.')), tapMe: @json(__('اكبسني لنكمّل الحكي 🎙️')),
        talk: @json(__('احكي معي وأنا بطلبلك')), talkOn: @json(__('عم نحكي… اكبس 🤖 لتوقف')), resume: @json(__('كمّل الحكي 🎙️')),
        busy: @json(__('سألتني كثير بسرعة 😅 استنّى دقيقة وجرّب كمان مرة.')),
        micDenied: @json(__('الميكروفون مسكّر لهالموقع. اكبس على القفل جنب عنوان الموقع واسمح بالميكروفون، وبعدين اكبسني.')),
        micMissing: @json(__('ما لقيت ميكروفون على هالجهاز.')),
        micSilent: @json(__('ما عم يوصلني صوت 🎙️ تأكد إن الميكروفون شغال، أو اكتبلي 💬')),
        notHeard: @json(__('ما سمعتك منيح، احكي كمان مرة.')), stillHere: @json(__('معك وبسمعك. احكيلي شو بدك، أو اكبسني لأسكّر.')), aList: @json(__('قائمة اختيار')), carryOn: @json('(الشاشة تغيّرت بعد اللي كبستيه. كمّلي كل الباقي من اللي طلبته بمرة وحدة، وبعدها قوليلي باختصار شو عملتي وشو ضل.)'),
        speechNet: @json(__('التعرّف على الصوت بدّه إنترنت، جرّب كمان مرة.')),
        sleepy: @json(__('رح أستنّاك 😊 اكبسني لما تكون جاهز.')),
        without: @json(__('بدون')), mealBack: @json(__('رجّعت')), mealCore: @json(__('هاد أساسي بالوجبة')), mealHint: @json(__('اكبس على أي مكوّن لتشيله')),
        good: @json(__('رد منيح')), bad: @json(__('مش هيك')), thanks: @json(__('شكراً، هيك بتعلّم 🌱')),
        today: @json(__('أسئلة اليوم')), listening: @json(__('عم بسمعك…')), noMic: @json(__('اسمح للموقع يستعمل الميكروفون وجرّب كمان مرة.')), book: @json(__('احجز')), cancel: @json(__('إلغاء')), cancelled: @json(__('انلغى')), stale: @json(__('انتهت صلاحيته، اطلبه من جديد')) };
    let state = null, csrf = null, conversationId = null, busy = false;

    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
    const inline = (s) => esc(s).replace(/\*\*(.+?)\*\*/g, '<b>$1</b>');
    const render = (text) => {
        let html = '', list = false;
        for (const line of String(text).split('\n')) {
            const item = line.match(/^\s*(?:[-•*]|\d+[.)])\s+(.*)$/);
            if (item) { if (!list) { html += '<ul>'; list = true; } html += `<li>${inline(item[1])}</li>`; continue; }
            if (list) { html += '</ul>'; list = false; }
            if (/^#{1,3}\s+/.test(line)) html += `<h4>${inline(line.replace(/^#{1,3}\s+/, ''))}</h4>`;
            else if (line.trim()) html += `<p>${inline(line)}</p>`;
        }
        return html + (list ? '</ul>' : '');
    };
    const money = (n) => n == null ? '' : `${Number(n).toLocaleString(undefined, {maximumFractionDigits: 2})} ₪`;
    const usage = (u) => { document.getElementById('ozSaUsage').textContent = u ? `${T.today}: ${u.used}/${u.limit}` : ''; };
    const scroll = () => { log.scrollTop = log.scrollHeight; };


    // ── Fulla's basket on the website: kept in this browser for the whole site; each shop gets its own order when sent.
    const BK = 'ozFullaBasket';
    const basketBox = document.getElementById('ozSaBasket'), basketBtn = document.getElementById('ozSaBasketBtn'), basketCount = document.getElementById('ozSaBasketCount');
    let basket = [];
    // An account made without a phone number: the basket asks for it once (the shop needs it to reach the customer).
    let knownPhone = @json(filled(auth()->user()?->phone));
    try { const kept = JSON.parse(localStorage.getItem(BK) || '[]'); if (Array.isArray(kept)) basket = kept.filter((l) => l && l.product_id && l.shop?.id); } catch (e) {}
    const list = (v) => (Array.isArray(v) ? v : []).map(String).sort().join(',');
    const sameLine = (a, b) => a.product_id === b.product_id && (a.variant_id || null) === (b.variant_id || null) && (a.size || '') === (b.size || '') && (a.color || '') === (b.color || '')
        && list(a.excluded) === list(b.excluded) && list(a.addons) === list(b.addons) && JSON.stringify(a.choices || []) === JSON.stringify(b.choices || []);
    // "بدون بصل" and "+ جبنة" show under the meal's name, as the restaurant will read them.
    const options = (l) => [l.size, l.color, l.choices_label, ...(l.addons || []).map((a) => `+ ${a}`), (l.excluded || []).length ? `${T.without} ${l.excluded.join('، ')}` : ''].filter(Boolean).join(' · ');
    const saveBasket = () => {
        basket.forEach((l, i) => { l.key = `L${i + 1}`; });
        try { localStorage.setItem(BK, JSON.stringify(basket)); } catch (e) {}
        drawBasket();
    };
    const addLines = (lines) => {
        let n = 0, onPage = 0;
        for (const l of lines || []) {
            const p = l.product || {};
            if (!p.id || !l.shop?.id) continue;
            const variant = (p.variants || []).find((v) => v.id === l.variant_id);
            const line = {product_id: p.id, name: p.name, image: p.image || null, price: Number(variant?.price ?? p.final_price ?? p.price ?? 0) + Number(l.extra || 0), qty: Math.max(1, Number(l.qty || 1)),
                shop: {id: l.shop.id, name: l.shop.name, type: l.shop.type}, variant_id: l.variant_id || null, size: l.size || null, color: l.color || null, url: l.url || null,
                excluded: Array.isArray(l.excluded) && l.excluded.length ? l.excluded.map(String) : undefined, addons: Array.isArray(l.addons) && l.addons.length ? l.addons.map(String) : undefined,
                // A meal's own choices (the drink, sauces…), as the restaurant's order takes them, and how they read.
                choices: Array.isArray(l.choices) && l.choices.length ? l.choices : undefined, choices_label: l.choices_label || undefined,
                meal: p.meal_parts?.parts?.length ? {shape: p.meal_parts.shape, parts: p.meal_parts.parts} : undefined, model: p.model_url || undefined};
            // On a restaurant's own page its meals go into that page's order (the "طلبك" the customer sees there),
            // not into a second basket of hers: one place to check and send from.
            if (window.OzRestaurant?.add && window.OzRestaurant.shopId === line.shop.id) {
                window.OzRestaurant.add({product_id: line.product_id, name: line.name, qty: line.qty, size: line.size, addons: line.addons || [], excluded: line.excluded || [], notes: '',
                    unit: line.price, choices: line.choices || [], choice_summary: line.choices_label || '', preparation_time: 0});
                n++; onPage++;
                continue;
            }
            const same = basket.find((b) => sameLine(b, line));
            if (same) same.qty = Math.min(50, same.qty + line.qty); else basket.push(line);
            n++;
        }
        if (onPage) setTimeout(() => note(T.inPageOrder, 'oz-sa-note ok'), 50);
        if (n) { saveBasket(); window.dispatchEvent(new CustomEvent('ozfulla:did', {detail: {k: 'add', t: (lines || []).map((l) => l.product?.name).filter(Boolean).join('، ')}})); }
        return n;
    };
    const byShop = () => basket.reduce((all, l) => { (all[l.shop.id] ||= {shop: l.shop, lines: []}).lines.push(l); return all; }, {});
    const note = (text, cls = 'oz-sa-note') => { const div = Object.assign(document.createElement('div'), {className: cls, textContent: text}); log.append(div); scroll(); return div; };
    // The product she's talking about pops up at once (photo, price, add, open), while she answers.
    // The 3D meal is loaded the first time a meal is shown.
    const whenMeal = (fn) => {
        if (window.OzmanMeal) return fn();
        window.addEventListener('ozmeal:ready', fn, {once: true});
        if (!document.getElementById('ozMealJs')) document.head.append(Object.assign(document.createElement('script'), {id: 'ozMealJs', type: 'module', src: @json(asset('meal-builder.js').'?v='.filemtime(public_path('meal-builder.js')))}));
    };
    const sheet = (p) => {
        document.getElementById('ozSaSheet')?.remove();
        if (!p?.id) return;
        const box = Object.assign(document.createElement('section'), {id: 'ozSaSheet', className: 'oz-sa-sheet'});
        box.setAttribute('role', 'dialog'); box.setAttribute('aria-label', p.name || '');
        const meal = p.meal_parts?.parts?.length ? p.meal_parts : null;
        let mealView = null;
        if (meal) box.classList.add('with-meal');
        box.innerHTML = `<button type="button" class="oz-sa-sheet-x" aria-label="${esc(T.close)}">×</button>
            ${meal ? '<div class="oz-sa-sheet-meal"></div>' : p.image ? `<span class="oz-sa-sheet-pic"><img src="${esc(p.image)}" alt=""></span>` : '<span class="ph"></span>'}
            <div class="oz-sa-sheet-info"><small>${esc(p.shop?.name)}</small><b>${esc(p.name)}</b>
            <span><bdi class="price">${money(p.final_price)}</bdi>${p.discount_price ? ` <s><bdi>${money(p.price)}</bdi></s>` : ''}</span>
            <div class="oz-sa-sheet-act">${p.has_options || p.needs_choice ? '' : `<button type="button" class="oz-sa-sheet-add">${esc(T.addIt)}</button>`}<a href="${esc(p.url)}">${esc(T.openIt)}</a></div></div>`;
        box.querySelector('.oz-sa-sheet-x').addEventListener('click', () => { mealView?.destroy(); box.remove(); });
        box.querySelector('.oz-sa-sheet-add')?.addEventListener('click', (e) => {
            const excluded = mealView?.removed() || [];
            if (addLines([{product: p, shop: p.shop, qty: 1, url: p.url, excluded}])) { drawBasket(); e.currentTarget.textContent = T.added; e.currentTarget.disabled = true; }
        });
        // In the furniture showroom the card keeps the piece's own photo (the 3D thumbnail came up empty there).
        if (!meal && p.image && document.body.dataset.template !== 'showroom') whenMeal(() => { if (box.isConnected) { const spec = window.OzmanMeal.specFor(p, {interactive: true}); if (spec) mealView = Object.assign(window.OzmanMeal.thumb(box.querySelector('.oz-sa-sheet-pic'), spec), {removed: () => []}); } });
        if (meal) whenMeal(() => {
            if (!box.isConnected) return;
            mealView = window.OzmanMeal.mount(box.querySelector('.oz-sa-sheet-meal'), {shape: meal.shape, parts: meal.parts, height: 200, chipsLabel: p.name,
                labels: {without: T.without, back: T.mealBack, core: T.mealCore, hint: T.mealHint},
                onChange: () => { const b = box.querySelector('.oz-sa-sheet-add'); if (b?.disabled) { b.disabled = false; b.textContent = T.addIt; } }});
        });
        document.body.append(box);
        requestAnimationFrame(() => box.classList.add('on'));
    };
    function drawBasket() {
        const count = basket.reduce((n, l) => n + l.qty, 0);
        basketCount.hidden = !count; basketCount.textContent = count;
        const fc = document.getElementById('ozFlyCount'); if (fc) { fc.hidden = !count; fc.textContent = count; }
        if (basketBox.hidden) return;
        const groups = Object.values(byShop());
        if (!groups.length) { basketBox.innerHTML = `<p class="oz-sa-bk-empty">${esc(T.basketEmpty)}</p>`; return; }
        basketBox.innerHTML = groups.map((g) => {
            const total = g.lines.reduce((n, l) => n + l.price * l.qty, 0);
            return `<section class="oz-sa-bk-shop" data-shop="${g.shop.id}"><h4>${esc(g.shop.name)}</h4>`
                + g.lines.map((l) => `<div class="oz-sa-bk-line" data-key="${l.key}"><span class="oz-sa-bk-pic" data-pic="${l.key}">${l.image ? `<img src="${esc(l.image)}" alt="">` : ''}</span><span>${esc(l.name)}${options(l) ? ` <small>${esc(options(l))}</small>` : ''}</span>`
                    + `<span class="oz-sa-bk-qty"><button type="button" data-step="-1" aria-label="−">−</button><b>${l.qty}</b><button type="button" data-step="1" aria-label="+">+</button></span>`
                    + `<b>${esc(money(l.price * l.qty))}</b></div>`).join('')
                + `<div class="oz-sa-bk-send"><label><input type="radio" name="t${g.shop.id}" value="pickup" checked> ${esc(T.pickup)}</label>`
                + `<label><input type="radio" name="t${g.shop.id}" value="delivery"> ${esc(T.delivery)}</label>`
                + `<input type="text" class="oz-sa-bk-address" maxlength="500" placeholder="${esc(T.address)}" aria-label="${esc(T.address)}" hidden>`
                + (knownPhone ? '' : `<input type="tel" class="oz-sa-bk-address oz-sa-bk-phone" inputmode="tel" autocomplete="tel" dir="ltr" maxlength="30" placeholder="${esc(T.phone)}" aria-label="${esc(T.phone)}">`)
                + `<button type="button" class="oz-sa-bk-go">${esc(T.sendShop)} · ${esc(money(total))}</button><small>${esc(T.payOnPickup)}</small></div></section>`;
        }).join('');
        drawBasketPics();
    }
    // Each line with its picture turning next to its name: the meal without what was taken out, the piece on its hanger,
    // the product's 3D model, or its photo as a turning card.
    let basketPics = [];
    function drawBasketPics() {
        basketPics.forEach((t) => t.destroy()); basketPics = [];
        whenMeal(() => basketBox.querySelectorAll('[data-pic]').forEach((box) => {
            const l = basket.find((x) => x.key === box.dataset.pic);
            const spec = l && window.OzmanMeal.specFor({image: l.image, model_url: l.model, meal_parts: l.meal, shop: l.shop, name: l.name}, {removed: l.excluded || []});
            if (spec) basketPics.push(window.OzmanMeal.thumb(box, spec));
        }));
    }
    basketBox.addEventListener('click', (e) => {
        const step = e.target.closest('[data-step]'), go = e.target.closest('.oz-sa-bk-go');
        if (step) {
            const line = basket.find((l) => l.key === step.closest('[data-key]').dataset.key);
            if (line) { line.qty += Number(step.dataset.step); if (line.qty < 1) basket = basket.filter((l) => l !== line); saveBasket(); }
        }
        if (go) {
            const box = go.closest('[data-shop]'), type = box.querySelector('input[type=radio]:checked')?.value || 'pickup';
            const address = box.querySelector('.oz-sa-bk-address:not(.oz-sa-bk-phone)').value.trim();
            if (type === 'delivery' && !address) { box.querySelector('.oz-sa-bk-address:not(.oz-sa-bk-phone)').focus(); note(T.needAddress, 'oz-sa-error'); return; }
            const phoneBox = box.querySelector('.oz-sa-bk-phone'), phone = phoneBox?.value.trim() || '';
            if (phoneBox && !phone) { phoneBox.focus(); note(T.needPhone, 'oz-sa-error'); return; }
            sendShop(Number(box.dataset.shop), basket.filter((l) => l.shop.id === Number(box.dataset.shop)).map((l) => l.key), type, address, go, phone);
        }
    });
    basketBox.addEventListener('change', (e) => {
        if (e.target.type === 'radio') e.target.closest('[data-shop]').querySelector('.oz-sa-bk-address:not(.oz-sa-bk-phone)').hidden = e.target.value !== 'delivery';
    });
    basketBtn.addEventListener('click', () => {
        basketBox.hidden = !basketBox.hidden; basketBtn.setAttribute('aria-expanded', String(!basketBox.hidden)); drawBasket();
    });
    // Sends the chosen lines of one shop as one order (pickup unless an address is given); the rest stays.
    async function sendShop(shopId, keys, type = 'pickup', address = '', button = null, phone = '') {
        const lines = basket.filter((l) => l.shop.id === shopId && keys.includes(l.key));
        if (!lines.length) return null;
        // Asked to send by voice, and the shop has no number to reach the customer: the basket opens on the field for it.
        if (!knownPhone && !phone) {
            if (basketBox.hidden) basketBtn.click();
            basketBox.querySelector('.oz-sa-bk-phone')?.focus(); note(T.needPhone, 'oz-sa-error');
            return null;
        }
        if (button) { button.disabled = true; button.textContent = T.sending; }
        try {
            const data = await post(urls.order(shopId, lines[0].shop.type === 'restaurant'), {order_type: type, customer_address: address || undefined, customer_phone: phone || undefined,
                items: lines.map((l) => ({product_id: l.product_id, qty: l.qty, variant_id: l.variant_id || undefined, size: l.size || undefined, color: l.color || undefined,
                    excluded: l.excluded?.length ? l.excluded : undefined, addons: l.addons?.length ? l.addons : undefined, choices: l.choices?.length ? l.choices : undefined}))});
            if (phone) knownPhone = true;
            basket = basket.filter((l) => !lines.includes(l)); saveBasket();
            note(T.sent.replace('__SHOP__', lines[0].shop.name).replace('__NUMBER__', data.order_number || ''), 'oz-sa-note ok');
            return data;
        } catch (e) {
            note(e.message, 'oz-sa-error'); drawBasket();
            return null;
        }
    }
    // Lines the robot chose (by key), sent shop by shop.
    async function sendKeys(keys) {
        const shops = [...new Set(basket.filter((l) => keys.includes(l.key)).map((l) => l.shop.id))];
        for (const shop of shops) await sendShop(shop, keys);
    }
    drawBasket();

    const bubble = (m) => {
        const div = document.createElement('div');
        div.className = `oz-sa-msg ${m.role}`;
        div.innerHTML = m.role === 'assistant' ? render(m.content) : `<p>${esc(m.content)}</p>`;
        log.append(div);
        if (m.role === 'assistant') lastLine.textContent = String(m.content || '').replace(/[*#_`]/g, '').replace(/\s+/g, ' ').slice(0, 140);
        if (m.role === 'assistant' && m.id) div.append(rateRow(m));
        const basket = (m.basket?.lines || []).map((l) => ({ ...l.product, url: l.url, shop: l.shop })).filter((b, i, all) => all.findIndex((x) => x.id === b.id) === i && !(m.products || []).some((p) => p.id === b.id));
        const cards = [...[...(m.products || []), ...basket].map((p) => `<a class="oz-sa-card" href="${esc(p.url)}">${p.image ? `<img src="${esc(p.image)}" alt="" loading="lazy">` : '<span class="ph"></span>'}<b>${esc(p.name)}</b><small>${esc(p.shop?.name)}</small><span><span class="price">${money(p.final_price)}</span>${p.discount_price ? `<s>${money(p.price)}</s>` : ''}</span></a>`),
            ...(m.shops || []).map((s) => `<a class="oz-sa-card" href="${esc(s.web_url)}">${s.logo ? `<img src="${esc(s.logo)}" alt="" loading="lazy">` : '<span class="ph"></span>'}<b>${esc(s.name)}</b><small>${esc(s.city || '')}</small></a>`)];
        if (cards.length) { const row = document.createElement('div'); row.className = 'oz-sa-cards'; row.innerHTML = cards.join(''); log.append(row); }
        (m.actions || []).forEach((a) => log.append(actionCard(a)));
        if (m.basket?.lines?.length && !m.robot) {
            const put = Object.assign(document.createElement('button'), {type: 'button', className: 'oz-sa-put', textContent: `🛒 ${T.putIn}`});
            put.onclick = () => { if (addLines(m.basket.lines)) { put.disabled = true; put.textContent = T.added; basketBox.hidden = false; basketBtn.setAttribute('aria-expanded', 'true'); drawBasket(); } };
            log.append(put);
        }
        scroll();
    };
    // 👍 / 👎 under her answer: she learns from these. Tapping the chosen one again takes it back.
    const rateRow = (m) => {
        const row = document.createElement('div');
        row.className = 'oz-sa-rate';
        const draw = () => {
            row.innerHTML = `<button type="button" data-good="1" aria-label="${esc(T.good)}" title="${esc(T.good)}" aria-pressed="${m.rating === 1}">👍</button>`
                + `<button type="button" data-good="0" aria-label="${esc(T.bad)}" title="${esc(T.bad)}" aria-pressed="${m.rating === -1}">👎</button>`
                + (row.dataset.thanks ? `<small>${esc(T.thanks)}</small>` : '');
            row.querySelectorAll('button').forEach((b) => b.onclick = async () => {
                const want = b.dataset.good === '1' ? 1 : -1;
                const good = m.rating === want ? null : want === 1;
                const before = m.rating;
                m.rating = good === null ? null : want; row.dataset.thanks = good === null ? '' : '1'; draw();
                try {
                    const r = await fetch(urls.rate(m.id), {method: 'PUT', credentials: 'same-origin', headers: {Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf || ''}, body: JSON.stringify({good, surface: 'web'})});
                    if (!r.ok) throw new Error();
                } catch (e) { m.rating = before; row.dataset.thanks = ''; draw(); }
            });
        };
        draw();
        return row;
    };
    // A booking the assistant prepared: "book" makes it, "cancel" drops it; afterwards the card says what happened.
    const actionCard = (a) => {
        const box = document.createElement('div');
        const draw = () => {
            box.className = `oz-sa-action ${a.status}`;
            const note = a.status === 'cancelled' ? T.cancelled : a.status === 'expired' ? T.stale : (a.result || '');
            box.innerHTML = `<b>${esc(a.summary)}</b>` + (a.status === 'pending'
                ? `<div><button type="button" class="oz-sa-book">${esc(T.book)}</button><button type="button" class="oz-sa-drop">${esc(T.cancel)}</button></div>`
                : (note ? `<small>${esc(note)}</small>` : ''));
            const decide = async (verb) => {
                box.querySelectorAll('button').forEach((b) => b.disabled = true);
                try { const data = await post(urls.action(a.id, verb)); Object.assign(a, data.action || {}, {result: data.message || data.action?.result}); }
                catch (e) { Object.assign(a, {status: 'failed', result: e.message}); }
                draw();
            };
            box.querySelector('.oz-sa-book')?.addEventListener('click', () => decide('confirm'));
            box.querySelector('.oz-sa-drop')?.addEventListener('click', () => decide('cancel'));
        };
        draw();
        return box;
    };
    const faceBig = document.getElementById('ozSaFaceBig').innerHTML;
    const welcome = () => {
        log.innerHTML = `<div class="oz-sa-welcome">${faceBig}<b>${esc(T.hello)}</b>${esc(T.intro)}<div class="oz-sa-chips"></div></div>`;
        const chips = log.querySelector('.oz-sa-chips');
        (state?.suggestions || []).forEach((s) => { const c = Object.assign(document.createElement('button'), {type: 'button', className: 'oz-sa-chip', textContent: s}); c.onclick = () => ask(s); chips.append(c); });
    };
    const guest = () => {
        log.innerHTML = `<div class="oz-sa-welcome">${faceBig}<b>${esc(T.hello)}</b>${esc(T.login)}<br><a class="oz-sa-login" href="${esc(urls.login)}">${esc(T.loginBtn)}</a></div>`;
        input.disabled = send.disabled = true;
    };

    async function load() {
        try {
            const r = await fetch(urls.state + (shopId ? `?shop_id=${shopId}` : ''), {credentials: 'same-origin', headers: {Accept: 'application/json'}});
            if (r.status === 401) return guest();
            state = await r.json();
            csrf = state.csrf; conversationId = state.conversation_id; usage(state.usage);
            if (!state.enabled) { log.innerHTML = `<div class="oz-sa-welcome">${esc(T.off)}</div>`; input.disabled = send.disabled = true; return; }
            log.innerHTML = '';
            state.messages.length ? state.messages.forEach(bubble) : welcome();
            input.focus();
        } catch (e) { log.innerHTML = `<div class="oz-sa-error">${esc(T.failed)}</div>`; }
    }

    async function post(url, body) {
        const r = await fetch(url, {method: 'POST', credentials: 'same-origin', headers: {Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf || ''}, body: JSON.stringify(body || {})});
        const data = await r.json().catch(() => ({}));
        if (r.status === 419) throw new Error(T.expired);
        // The framework's "Too Many Attempts." (asking too fast) in her words; a daily limit keeps its own message.
        if (r.status === 429 && (!data.message || /too many attempts/i.test(data.message))) throw new Error(T.busy);
        if (!r.ok) throw new Error(data.message || T.failed);
        return data;
    }

    // robot: spoken in a conversation with Fulla (🤖): a short answer in her voice, and she adds to her basket, opens pages and
    // sends orders herself. Returns where to go next, if she opened a page.
    async function ask(text, {robot = false, carryOn = 0} = {}) {
        text = String(text ?? input.value).trim();
        if (!text || busy || !state) return null;
        busy = true; send.disabled = true;
        if (log.querySelector('.oz-sa-welcome')) log.innerHTML = '';
        log.querySelector('.oz-sa-error')?.remove();
        // (A step she takes on her own to finish what was asked is not shown as the customer's words.)
        if (!carryOn) bubble({role: 'user', content: text});
        input.value = '';
        const typing = Object.assign(document.createElement('div'), {className: 'oz-sa-typing', textContent: T.typing}); log.append(typing); scroll();
        window.OzmanAvatar?.set('thinking');
        let next = null, more = false;
        try {
            // The website's basket takes a meal with its size, choices, parts left out and extras.
            const body = {message: text, conversation_id: conversationId, shop_id: shopId, page: pageNow(), meal_changes: true, meal_choices: true};
            if (robot) Object.assign(body, {via: 'robot', surface: 'web', no_audio: true, screen: document.title.slice(0, 190),
                basket: basket.slice(0, 30).map((l) => ({key: l.key, name: String(l.name).slice(0, 120), qty: l.qty, shop: String(l.shop.name).slice(0, 120), price: l.price, options: options(l) || undefined}))});
            const data = await post(urls.send, body);
            conversationId = data.conversation_id; usage(data.usage);
            const m = {...data.message, robot};
            if (robot) {
                typing.remove();
                // A product she's opening shows straight away; its page follows when she has finished talking.
                const here = m.open?.url && location.href.split('#')[0] === m.open.url;
                // A page can take her "open" itself (the walk-in shop room walks you to the product instead).
                const handled = !!m.open && !window.dispatchEvent(new CustomEvent('ozfulla:open', {detail: m.open, cancelable: true}));
                if (m.open?.page === 'product' && m.open.product && !here && !handled) sheet(m.open.product);
                // Her voice made on the server comes with the answer; the text shows as she starts talking.
                let shown = false;
                const show = () => { if (!shown) { shown = true; bubble(m); flyText(m.content); } };
                // Her words and what she does show at once; her voice follows, first sentence first (it is made while
                // the rest is, so nothing waits for the whole reading).
                show();
                const mealPage = fillMeal(m.meal);
                if (m.basket?.lines?.length && addLines(m.basket.lines)) { basketBox.hidden = false; basketBtn.setAttribute('aria-expanded', 'true'); drawBasket(); }
                const acting = m.acts?.length ? runActs(m.acts) : null;
                if (data.audio?.data && window.OzmanVoice?.playAudio) await window.OzmanVoice.playAudio(data.audio.data, data.audio.type);
                else if (window.OzmanVoice) { await window.OzmanVoice.speakThen(m.content, voiceLang); while (window.OzmanVoice.busy()) await new Promise((r) => setTimeout(r, 150)); }
                if (acting) await acting;
                if (mealPage) next = mealPage;
                more = !next && !!m.more;
                if (m.send?.length) await sendKeys(m.send);
                if (m.open?.page === 'basket') { basketBox.hidden = false; basketBtn.setAttribute('aria-expanded', 'true'); drawBasket(); if (talking) panel.hidden = false; }
                else if (m.open?.url && !handled && location.href.split('#')[0] !== m.open.url) next = m.open.url;
                if (!next && m.guide?.length) await runGuide(m.guide);
                if (!next && m.coach?.length) runCoach(m.coach);   // not awaited: they can keep talking while she coaches
            } else {
                // When she reads it, the text appears as she starts talking (not seconds before her voice).
                if ((speakReplies || spoken) && window.OzmanVoice) await window.OzmanVoice.speakThen(m.content, voiceLang);
                bubble(m);
                // Something to see on the page (a product she opens, a page): the panel steps aside.
                const handledHere = !!m.open && !window.dispatchEvent(new CustomEvent('ozfulla:open', {detail: m.open, cancelable: true}));
                if (m.open?.page === 'product' && m.open.product && !handledHere) { sheet(m.open.product); if (phone()) minimize(); }
                else if (handledHere) minimize();
                if (m.coach?.length) { panel.hidden = true; showFly(true); runCoach(m.coach); }
                const mealPage = fillMeal(m.meal);
                if (mealPage) next = mealPage; else if (m.meal && phone()) minimize();
                if (m.acts?.length) { showFly(true); await runActs(m.acts); }
                more = !next && !!m.more;
            }
        } catch (e) {
            const err = Object.assign(document.createElement('div'), {className: 'oz-sa-error', textContent: e.message}); log.append(err); scroll();
        } finally {
            typing.remove(); busy = false; send.disabled = false; spoken = false; if (!robot) input.focus();
            if (!window.OzmanVoice?.busy()) window.OzmanAvatar?.set('idle');
        }
        // What she pressed opened something new and the job isn't finished: she looks at the screen again and
        // carries on by herself (a few times at most), instead of handing the rest to the customer.
        if (more && carryOn < 3) { await wait(500); return ask(T.carryOn, {robot, carryOn: carryOn + 1}); }
        return next;
    }

    // Voice: the mic fills the box as you talk and sends when you stop; replies are read aloud when 🔊 is on (or after you spoke).
    const voiceLang = @json($saLocale);
    window.OzmanVoice?.configure({speechUrl: @json(route('assistant.speech')), csrf: () => csrf || ''});
    const mic = document.getElementById('ozSaMic'), voiceBtn = document.getElementById('ozSaVoice');
    let speakReplies = false, spoken = false, stopListening = null;
    try { speakReplies = localStorage.getItem('ozSaSpeak') === '1'; } catch (e) {}
    const drawVoice = () => { voiceBtn.setAttribute('aria-pressed', String(speakReplies)); voiceBtn.querySelector('.ic').textContent = speakReplies ? '🔊' : '🔈'; };
    drawVoice();
    voiceBtn.addEventListener('click', () => {
        speakReplies = !speakReplies; drawVoice();
        if (!speakReplies) window.OzmanVoice?.stopSpeaking();
        try { localStorage.setItem('ozSaSpeak', speakReplies ? '1' : '0'); } catch (e) {}
    });
    if (window.OzmanVoice?.canListen) {
        mic.hidden = false;
        mic.addEventListener('click', () => {
            if (stopListening) { stopListening(); return; }
            if (busy || !state || input.disabled) return;
            const before = input.placeholder;
            mic.classList.add('on'); input.value = ''; input.placeholder = T.listening;
            stopListening = window.OzmanVoice.listen({lang: voiceLang,
                onText: (text) => { input.value = text; },
                onError: (error) => { if (error === 'not-allowed' || error === 'service-not-allowed') { const err = Object.assign(document.createElement('div'), {className: 'oz-sa-error', textContent: T.noMic}); log.append(err); scroll(); } },
                onEnd: (text) => {
                    mic.classList.remove('on'); input.placeholder = before; stopListening = null;
                    if (text.trim()) { spoken = true; ask(text); }
                }});
        });
    }

    // ── Fulla flying over the page: home in the corner, beside a button when she points at it.
    const fly = document.getElementById('ozFly'), flyFace = document.getElementById('ozFlyFace'), flyBubble = document.getElementById('ozFlyBubble');
    const flyRing = document.getElementById('ozFlyRing'), flyCount = document.getElementById('ozFlyCount');
    const rtl = fly.dataset.dir === 'rtl';
    const flyText = (text) => { flyBubble.textContent = String(text || '').replace(/\*\*/g, '').slice(0, 260); flyBubble.hidden = !flyBubble.textContent; };
    const flyAt = (x, y) => {
        const w = 72, h = 88;
        x = Math.max(8, Math.min(window.innerWidth - w - 8, x)); y = Math.max(8, Math.min(window.innerHeight - h - 8, y));
        // Her face is the anchor: on the right half her bubble opens to the left of it, else to the right.
        const right = x + w / 2 > window.innerWidth / 2;
        fly.classList.toggle('right', right);
        fly.style.top = `${y}px`;
        if (right) { fly.style.left = 'auto'; fly.style.right = `${window.innerWidth - x - w}px`; }
        else { fly.style.right = 'auto'; fly.style.left = `${x}px`; }
    };
    // Her corner: the start side on wide screens; on phones the left, away from the share button and the type bubbles.
    const flyHome = () => {
        flyRing.hidden = true;
        const wide = window.innerWidth > 600;
        let right = wide && rtl;
        // A page whose own buttons sit in her corner (a template's showcase: price and "add") sends her to the other side on wide screens.
        if (wide && document.body.dataset.flyHome === 'far') right = !right;
        // On a phone a page can say how far down she rests (a share of the screen's height), where her usual corner would sit on its words.
        const phoneTop = !wide && Number(document.body.dataset.flyPhoneTop);
        if (phoneTop && document.body.dataset.flyPhoneSide === 'right') right = true;
        flyAt(right ? window.innerWidth - 84 : 8, phoneTop ? Math.round(window.innerHeight * phoneTop) : window.innerHeight - 262);
    };
    const showFly = (on) => { fly.hidden = !on; if (on) { flyHome(); flyCount.hidden = basketCount.hidden; flyCount.textContent = basketCount.textContent; } else flyRing.hidden = true; };
    window.addEventListener('resize', () => { if (!fly.hidden && flyRing.hidden) flyHome(); });
    const visible = (el) => { if (!el || el.closest('#ozFly')) return false; const r = el.getBoundingClientRect(); return r.width > 0 && r.height > 0 && getComputedStyle(el).visibility !== 'hidden'; };
    const first = (selectors) => { for (const sel of selectors) { const el = [...document.querySelectorAll(sel)].find((e) => visible(e) && !e.closest('#ozSaPanel')); if (el) return el; } return null; };
    const byWords = (re) => [...document.querySelectorAll('a, button, [role=button], input[type=submit]')].find((el) => visible(el) && !el.closest('#ozSaPanel')
        && re.test(`${el.textContent || ''} ${el.value || ''} ${el.getAttribute('aria-label') || ''} ${el.title || ''}`.replace(/\s+/g, ' ').trim()));
    // Each website spot: the page's own element by id first, then by what the button says (Arabic, Hebrew or English).
    const SPOTS = {
        'fulla.basket': () => basketBtn, 'fulla.send': () => basketBox.querySelector('.oz-sa-bk-go'), 'fulla.talk': () => talkBtn,
        'page.cart': () => first(['#navCartBtn', '#cartButton', '#mobileCart', '#openBeautyCart', '[data-cart-open]', '.cart-button', '.mobile-cart']) || byWords(/السلة|سلتي|\bcart\b|basket|סל/i),
        'page.add': () => first(['[data-add-product]', '#modalAddToCartBtn', '.add-to-cart', '[data-add-to-cart]', '.add-beauty-cart']) || byWords(/أضف|اضف|ضيف|add to (cart|basket)|הוסף/i),
        'page.checkout': () => first(['#sendOrder', '#cartCheckoutBtn', '[data-checkout]']) || byWords(/إتمام|اتمام|أرسل الطلب|ارسال الطلب|إرسال الطلب|اطلب الآن|checkout|send order|order now|שלח/i),
        'page.search': () => first(['#navSearchBtn', 'input[type=search]', '[data-search-open]', 'input[name=q]', 'input[name=search]']) || byWords(/بحث|دوّر|search|חיפוש/i),
        'page.categories': () => first(['[data-category]', '.category-tabs button', '.categories a', '.category-chip', '.cat-tabs button', 'nav[aria-label] a']),
        'page.whatsapp': () => first(['a[href*="wa.me"]', 'a[href*="whatsapp"]']),
        'page.location': () => first(['a[href*="maps.google"]', 'a[href*="google.com/maps"]', 'a[href*="waze"]', '[data-map]']) || byWords(/الموقع|خريطة|location|map|מיקום/i),
        'page.follow': () => first(['[data-follow-shop]', '[data-follow]']) || byWords(/تابع|متابعة|follow|עקוב/i),
        'page.reviews': () => first(['a[href*="/reviews"]', '[data-reviews]']) || byWords(/تقييم|reviews|ביקורות/i),
        'page.language': () => first(['[data-language-switcher]', '.public-language-switcher', 'a[href*="/language/"]', 'a[href*="lang="]']),
        'page.account': () => first(['a[href*="/community/account"]', 'a[href*="/community/login"]']) || byWords(/حسابي|تسجيل الدخول|sign in|account|חשבון|התחבר/i),
    };
    let ringFor = null;
    const placeRing = () => {
        if (!ringFor) return;
        const r = ringFor.getBoundingClientRect();
        Object.assign(flyRing.style, {left: `${r.left - 6}px`, top: `${r.top - 6}px`, width: `${r.width + 12}px`, height: `${r.height + 12}px`});
    };
    window.addEventListener('scroll', placeRing, {passive: true});
    const wait = (ms) => new Promise((r) => setTimeout(r, ms));
    // Flies beside the element, rings it, and waits for the tap on it (or a while); then the next step.
    async function pointAt(el, say) {
        el.scrollIntoView({block: 'center', behavior: 'smooth'});
        await wait(500);
        const r = el.getBoundingClientRect();
        flyAt(r.left + r.width / 2 - 36, r.top > 120 ? r.top - 100 : r.bottom + 12);
        ringFor = el; placeRing(); flyRing.hidden = false;
        flyText(say);
        await new Promise((resolve) => {
            const done = () => { clearTimeout(timer); el.removeEventListener('pointerdown', done, true); resolve(); };
            const timer = setTimeout(done, 15000);
            el.addEventListener('pointerdown', done, true);
        });
        ringFor = null; flyRing.hidden = true;
        await wait(350);
    }
    let guiding = false;
    // Her chat panel sits where she floats: while it is open she is in it (except when she points at its buttons).
    new MutationObserver(() => {
        if (!panel.hidden && !guiding) { fly.hidden = true; flyRing.hidden = true; }
        else if (panel.hidden && fly.hidden) showFly(true);
    }).observe(panel, {attributes: true, attributeFilter: ['hidden']});
    async function runGuide(steps) {
        guiding = true;
        for (const step of steps || []) {
            if (!talking && fly.hidden) break;
            if (String(step.spot).startsWith('fulla.')) {
                panel.hidden = false;
                if (step.spot === 'fulla.send') { basketBox.hidden = false; basketBtn.setAttribute('aria-expanded', 'true'); drawBasket(); }
            }
            const el = SPOTS[step.spot]?.();
            if (!el || !visible(el)) { flyText(T.notHere); await wait(1800); continue; }
            await pointAt(el, step.say);
        }
        guiding = false;
        if (talking) panel.hidden = true;
        flyHome();
    }
    // ── Watching the page: what is on it and what the customer just did, so she can follow along like someone next
    // to them. Kept for the visit (sessionStorage), sent with each question, never more than the last few things.
    const trail = (() => { try { return JSON.parse(sessionStorage.getItem('ozFullaTrail') || '[]'); } catch (e) { return []; } })();
    const spotHas = (spot, el) => { try { const t = SPOTS[spot]?.(); return !!t && (t === el || t.contains(el) || el.contains(t)); } catch (e) { return false; } };
    const productOf = (el) => { const card = el?.closest?.('[data-product-id], [data-like-product], [data-id]'); const id = card && Number(card.dataset.productId || card.dataset.likeProduct || card.dataset.id); return id || null; };
    function track(k, t, {el = null, ...extra} = {}) {
        const e = {k, t: String(t || '').replace(/\s+/g, ' ').trim().slice(0, 70), at: Date.now(), ...extra};
        trail.push(e);
        while (trail.length > 14) trail.shift();
        try { sessionStorage.setItem('ozFullaTrail', JSON.stringify(trail)); } catch (_) {}
        coachSaw({...e, el});
    }
    // A meal's options window she fills: on that restaurant's page it is ticked live; from anywhere else the page
    // is opened first and filled when it has loaded (returns that page's address then).
    const MEAL_KEY = 'ozFullaMealFill';
    const fillMeal = (meal) => {
        if (!meal?.product_id) return null;
        if (window.OzRestaurant?.fill && window.OzRestaurant.shopId === meal.shop_id) { window.OzRestaurant.fill(meal); return null; }
        try { sessionStorage.setItem(MEAL_KEY, JSON.stringify({...meal, at: Date.now()})); } catch (e) {}
        return meal.url || null;
    };
    window.addEventListener('load', () => {
        let waiting = null;
        try { waiting = JSON.parse(sessionStorage.getItem(MEAL_KEY) || 'null'); sessionStorage.removeItem(MEAL_KEY); } catch (e) {}
        if (waiting && Date.now() - waiting.at < 60000 && window.OzRestaurant?.fill && window.OzRestaurant.shopId === waiting.shop_id) setTimeout(() => window.OzRestaurant.fill(waiting), 900);
    });
    // She comes along into a meal's options window (a dialog sits above everything else on the page), says what she
    // can do there, and goes back to her place when it closes.
    window.addEventListener('ozman:meal-sheet', (event) => {
        const {open, dialog} = event.detail || {};
        const home = open && dialog ? dialog : document.body;
        [fly, flyRing, panel].forEach((el) => { if (el && el.parentElement !== home) home.append(el); });
        document.body.classList.toggle('oz-sheet-open', !!open);
        if (open) { showFly(true); if (!window.OzmanVoice?.busy?.() && !busy) flyText(T.sheetHint); }
        else if (flyBubble.textContent === T.sheetHint) flyText('');
    });
    // Everything that can be pressed or filled on the screen now, so she can do it for the customer: each gets an
    // id she can name. With a window open over the page only what is in it counts (and her own basket). Passwords,
    // card fields and files are never listed. "ask": pressing it sends, pays, deletes or signs out.
    const RISKY = /اطلب|ابعت|أرسل|ارسل|تأكيد الطلب|أكّد الطلب|ادفع|دفع|احذف|حذف|تسجيل الخروج|خروج|إلغاء الطلب|שלח|הזמ|תשלום|מחק|התנתק|send|order now|place order|pay|checkout|delete|remove account|log ?out|sign ?out/i;
    const controlsNow = () => {
        document.querySelectorAll('[data-oz-ctl]').forEach((el) => el.removeAttribute('data-oz-ctl'));
        const top = [...document.querySelectorAll('dialog[open]')].pop();
        const scopes = top ? [top] : [document.body];
        if (!panel.hidden && !basketBox.hidden && !top?.contains(basketBox)) scopes.push(basketBox);
        const out = [];
        const text = (s) => String(s || '').replace(/\s+/g, ' ').trim();
        for (const scope of scopes) {
            for (const el of scope.querySelectorAll('button, a[href], input, select, textarea, [role=button], summary')) {
                if (out.length >= 220) break;
                if (el.closest('#ozFly, #ozFlyRing') || (el.closest('#ozSaPanel') && !el.closest('#ozSaBasket')) || el.disabled || el.closest('[hidden], [aria-hidden=true], [inert]')) continue;
                const type = (el.getAttribute('type') || '').toLowerCase();
                if (['hidden', 'password', 'file'].includes(type) || /^cc-|one-time-code|password/.test(el.autocomplete || '')) continue;
                const box = el.getBoundingClientRect();
                const seen = box.width > 0 && box.height > 0 && getComputedStyle(el).visibility !== 'hidden';
                // A radio or checkbox drawn by its label still counts when the label is seen.
                const byLabel = el.closest('label') || (el.id ? document.querySelector(`label[for="${CSS.escape(el.id)}"]`) : null) || null;
                if (!seen && !(byLabel && byLabel.getBoundingClientRect().width > 0)) continue;
                const tag = el.tagName;
                const kind = tag === 'SELECT' ? 'select' : tag === 'TEXTAREA' ? 'text' : tag === 'INPUT' ? (type === 'radio' ? 'radio' : type === 'checkbox' ? 'checkbox' : ['button', 'submit', 'reset', 'image'].includes(type) ? 'button' : 'text') : tag === 'A' ? 'link' : 'button';
                let label = text(el.getAttribute('aria-label') || (kind === 'select' ? (byLabel?.textContent || el.title || T.aList) : kind === 'text' ? (byLabel?.textContent || el.placeholder || el.name) : (el.textContent || el.value || el.title || byLabel?.textContent)));
                if (kind === 'radio' || kind === 'checkbox') label = text(el.getAttribute('aria-label') || byLabel?.textContent || el.value);
                if (!label) continue;
                const state = kind === 'text' ? text(el.value).slice(0, 80) : kind === 'select' ? 'chosen: ' + text(el.selectedOptions[0]?.textContent) + '; options: ' + [...el.options].slice(0, 8).map((o) => text(o.textContent)).join(' / ')
                    : (kind === 'radio' || kind === 'checkbox') ? (el.checked ? 'on' : 'off') : '';
                // What is really on top where it stands comes first (a panel open over the page before the page
                // under it), then the rest of the screen, then what needs scrolling to.
                const spot = seen ? box : byLabel.getBoundingClientRect();
                const onScreen = spot.bottom > 0 && spot.top < window.innerHeight && spot.right > 0 && spot.left < window.innerWidth;
                const at = onScreen ? document.elementFromPoint(Math.min(window.innerWidth - 1, Math.max(0, spot.left + spot.width / 2)), Math.min(window.innerHeight - 1, Math.max(0, spot.top + spot.height / 2))) : null;
                const onTop = !!at && (at === el || el.contains(at) || at.contains(el) || byLabel?.contains(at) || !!at.closest('#ozFly'));
                out.push({el, rank: onTop ? 0 : onScreen ? 2 : 1, kind, label: label.slice(0, 88), state: state.slice(0, 88) || undefined,
                    ask: (kind === 'button' || kind === 'link') && (RISKY.test(label) || type === 'submit' && !!el.closest('form[method=post], form[action*=order], form[action*=checkout]')) || undefined});
            }
        }
        return out.length ? out.sort((a, b) => a.rank - b.rank).slice(0, 60).map(({el, rank, ...control}, i) => { el.setAttribute('data-oz-ctl', `c${i + 1}`); return {id: `c${i + 1}`, ...control}; }) : undefined;
    };
    // She does it in front of the customer: flies to each control, rings it, says a word, then presses or fills it.
    async function runActs(steps) {
        for (const step of steps || []) {
            const el = document.querySelector(`[data-oz-ctl="${step.id}"]`);
            if (!el) { flyText(T.notHere); await wait(1200); continue; }
            const shown = el.getBoundingClientRect().width > 0 ? el : (el.closest('label') || el);
            if (el.closest('#ozSaBasket')) { panel.hidden = false; basketBox.hidden = false; }
            shown.scrollIntoView({block: 'center', behavior: 'smooth'});
            await wait(450);
            const r = shown.getBoundingClientRect();
            flyAt(Math.max(8, Math.min(window.innerWidth - 84, r.left + r.width / 2 - 36)), r.top > 120 ? r.top - 100 : r.bottom + 12);
            ringFor = shown; placeRing(); flyRing.hidden = false;
            if (step.say) flyText(step.say);
            await wait(650);
            const fire = (name) => el.dispatchEvent(new Event(name, {bubbles: true}));
            if (step.do === 'type') {
                el.focus({preventScroll: true});
                const setter = Object.getOwnPropertyDescriptor(el.tagName === 'TEXTAREA' ? HTMLTextAreaElement.prototype : HTMLInputElement.prototype, 'value')?.set;
                const words = String(step.value || '');
                // Written a few letters at a time, so it reads as typing.
                for (let n = 1; n <= words.length; n += Math.max(1, Math.ceil(words.length / 14))) { setter ? setter.call(el, words.slice(0, n)) : (el.value = words.slice(0, n)); fire('input'); await wait(45); }
                setter ? setter.call(el, words) : (el.value = words); fire('input'); fire('change');
            } else if (step.do === 'choose') {
                const want = String(step.value || '').replace(/\s+/g, ' ').trim();
                const option = [...el.options].find((o) => o.textContent.replace(/\s+/g, ' ').trim() === want || o.value === want) || [...el.options].find((o) => o.textContent.includes(want));
                if (option) { el.value = option.value; fire('input'); fire('change'); }
            } else if (step.do === 'tick' || step.do === 'untick') {
                if (el.checked !== (step.do === 'tick')) el.click();
            } else el.click();
            await wait(550);
            ringFor = null; flyRing.hidden = true;
        }
        flyHome();
    }
    const pageNow = () => {
        const shown = location.pathname.match(/^\/p\/(\d+)/);
        const ago = (ms) => (ms < 60000 ? `${Math.round(ms / 1000)}s` : `${Math.round(ms / 60000)}m`);
        return {
            path: location.pathname.slice(0, 190),
            heading: (document.querySelector('h1')?.textContent || document.title || '').replace(/\s+/g, ' ').trim().slice(0, 150),
            product: shown ? Number(shown[1]) : (window.OzmanRoom?.focused?.() || null),
            trail: trail.slice(-12).map((e) => `${e.k}: ${e.t}${e.pid ? ` (product ${e.pid})` : ''} (${ago(Date.now() - e.at)} ago)`.slice(0, 138)),
            coaching: coachNow(),
            sheet: window.OzRestaurant?.sheet?.() || undefined,
            controls: controlsNow(),
        };
    };
    document.addEventListener('click', (ev) => {
        const el = ev.target.closest?.('a, button, [role=button], label, summary, [data-product-id], [data-like-product], [data-id]');
        if (!el || el.closest('#ozFly, .oz-fly-ring')) return;
        const label = (el.getAttribute('aria-label') || el.textContent || el.value || el.title || '').trim() || el.tagName.toLowerCase();
        const mine = !!el.closest('#ozSaPanel');   // her own buttons (basket, send…): noted as hers, never "the wrong tap"
        const k = mine ? (spotHas('fulla.send', el) ? 'checkout' : 'tap') : spotHas('page.checkout', el) ? 'checkout' : spotHas('page.add', el) ? 'add' : spotHas('page.cart', el) ? 'cart' : 'tap';
        track(k, (mine ? `${@json($saName)}: ` : '') + label, {pid: mine ? null : productOf(el), el, mine});
    }, true);
    document.addEventListener('change', (ev) => {
        const el = ev.target;
        if (!el.matches?.('select, input[type=radio], input[type=checkbox]') || el.closest('#ozSaPanel')) return;
        const picked = el.matches('select') ? el.selectedOptions?.[0]?.textContent : (el.closest('label')?.textContent || el.value);
        track('choose', `${el.name || ''} ${picked || ''}`);
    }, true);
    window.addEventListener('ozfulla:did', (e) => track(e.detail?.k || 'did', e.detail?.t || ''));

    // ── Coach: step by step with a new or unsure customer. She points at one button, waits until they really did it
    // (watching the page), praises them, then the next; reminders when they're stuck, a word when they tap elsewhere.
    // The steps left survive a page change (sessionStorage), so "open the product" carries on on the product's page.
    let coach = null;
    try { coach = JSON.parse(sessionStorage.getItem('ozCoach') || 'null'); } catch (e) {}
    const saveCoach = () => { try { if (coach) sessionStorage.setItem('ozCoach', JSON.stringify({steps: coach.steps, i: coach.i, at: Date.now()})); else sessionStorage.removeItem('ozCoach'); } catch (e) {} };
    const coachNow = () => { const step = coach?.steps?.[coach.i]; return step ? `step ${coach.i + 1} of ${coach.steps.length}: "${step.say}" (waiting for: ${step.wait_for})` : ''; };
    let coachWaiter = null;
    function coachSaw(e) {
        const step = coach?.steps?.[coach.i];
        if (!step || !coachWaiter) return;
        const onSpot = e.el && spotHas(step.spot, e.el);
        const done = step.wait_for === e.k || (step.wait_for === 'tap' && onSpot) || (step.wait_for === 'add' && e.k === 'add') || (step.wait_for === 'cart' && (e.k === 'cart' || (e.k === 'tap' && onSpot)));
        if (done) { coachWaiter(true); return; }
        if (e.k === 'tap' && !onSpot && !e.mine && !coachWaiter.warned) { coachWaiter.warned = true; flyText(T.coachOther); }
    }
    async function runCoach(steps, from = 0) {
        coach = {steps, i: from}; saveCoach();
        guiding = true; hideHint(); fly.classList.add('coaching');
        while (coach && coach.i < coach.steps.length) {
            const step = coach.steps[coach.i];
            if (String(step.spot).startsWith('fulla.')) { panel.hidden = false; setSize('half'); }
            const el = SPOTS[step.spot]?.();
            if (el && visible(el)) {
                el.scrollIntoView({block: 'center', behavior: 'smooth'});
                await wait(450);
                const r = el.getBoundingClientRect();
                flyAt(r.left + r.width / 2 - 36, r.top > 120 ? r.top - 100 : r.bottom + 12);
                ringFor = el; placeRing(); flyRing.hidden = false;
            } else { flyHome(); }
            flyText(`${coach.i + 1}/${coach.steps.length} · ${step.say}`);
            const ok = await new Promise((resolve) => {
                const reminders = [setTimeout(() => flyText(T.coachStuck), 22000), setTimeout(() => flyText(T.coachStuck2), 50000)];
                const timeout = setTimeout(() => finish(false), 110000);
                // A step that opens another page: when the page goes while it waits, the step is done (it carries on there).
                const onLeave = () => { if (coachWaiter === finish && coach && ['page', 'tap'].includes(step.wait_for)) { coach.i++; saveCoach(); } };
                function finish(result) { reminders.forEach(clearTimeout); clearTimeout(timeout); window.removeEventListener('pagehide', onLeave); coachWaiter = null; resolve(result); }
                coachWaiter = finish;
                window.addEventListener('pagehide', onLeave);
            });
            ringFor = null; flyRing.hidden = true;
            if (!coach) return;
            if (!ok) { flyText(T.coachPaused); coach = null; saveCoach(); break; }
            flyText(step.praise || T.coachGood);
            coach.i++; saveCoach();
            await wait(1100);
        }
        if (coach) { flyText(T.coachDone); coach = null; saveCoach(); }
        guiding = false; fly.classList.remove('coaching'); flyHome();
    }
    track('page', document.title);
    // Back on a new page in the middle of coaching: carry on from the next step.
    if (coach?.steps?.length && coach.i < coach.steps.length && Date.now() - Number(coach.at || 0) < 10 * 60 * 1000) {
        const resumeAt = coach.i;
        setTimeout(() => { showFly(true); runCoach(coach.steps, resumeAt); }, 900);
    } else { coach = null; saveCoach(); }

    // Like the robot in the app: she is there from the start; a tap on her and you talk (signed in, with a mic),
    // otherwise her chat opens. While talking, a tap shows the conversation; × stops it.
    // ── The panel's size. Phones: a sheet from the bottom (half, full, or a small bar), so the page stays in sight; it
    // shrinks to the bar by itself when she shows something on the page or the customer taps the page.
    const phone = () => window.matchMedia('(max-width: 640px)').matches;
    const setSize = (size) => { panel.dataset.size = size; panel.setAttribute('aria-expanded', String(size !== 'mini')); };
    const minimize = () => { if (!panel.hidden) setSize('mini'); };
    setSize('half');
    const grip = document.getElementById('ozSaGrip');
    let dragFrom = null;
    grip.addEventListener('pointerdown', (e) => { dragFrom = e.clientY; grip.setPointerCapture(e.pointerId); });
    grip.addEventListener('pointerup', (e) => {
        const dy = dragFrom == null ? 0 : e.clientY - dragFrom;
        dragFrom = null;
        const order = ['mini', 'half', 'full'];
        const at = order.indexOf(panel.dataset.size || 'half');
        if (Math.abs(dy) < 8) setSize(panel.dataset.size === 'mini' ? 'half' : 'mini');      // a tap
        else setSize(order[Math.max(0, Math.min(2, at + (dy < 0 ? 1 : -1) * (Math.abs(dy) > 220 ? 2 : 1)))]);
    });
    document.getElementById('ozSaMin').addEventListener('click', () => setSize('mini'));
    // The small bar opens again with a tap on it (not on its buttons).
    panel.querySelector('.oz-sa-head').addEventListener('click', (e) => { if (panel.dataset.size === 'mini' && !e.target.closest('button')) setSize('half'); });
    document.addEventListener('pointerdown', (e) => {
        if (!phone() || panel.hidden || panel.dataset.size === 'mini') return;
        if (e.target.closest('#ozSaPanel, #ozFly, .oz-sa-sheet, .oz-fly-ring')) return;
        minimize();
    }, true);
    // First time: show where to tap to talk.
    const hint = document.getElementById('ozSaHint');
    let hintTimer = null;
    const hideHint = () => { hint.hidden = true; talkBtn?.classList.remove('hinting'); clearTimeout(hintTimer); };
    const maybeHint = () => {
        let seen = false;
        try { seen = localStorage.getItem('ozSaHinted') === '1'; localStorage.setItem('ozSaHinted', '1'); } catch (e) {}
        if (seen || talkBtn.hidden) return;
        hint.hidden = false; talkBtn.classList.add('hinting');
        hintTimer = setTimeout(hideHint, 9000);
    };
    const openPanel = () => {
        panel.hidden = false; setSize(phone() ? 'half' : 'full');
        if (!state) load().then(maybeHint); else { maybeHint(); if (!talking && !phone()) input.focus(); }
    };
    flyFace.addEventListener('click', async () => {
        if (fly.dataset.resume === '1') { delete fly.dataset.resume; setTalk(true); talkLoop(); return; }
        if (talking) { panel.hidden = !panel.hidden; return; }
        if (!state) await load();
        if (state?.enabled && !input.disabled && !talkBtn.hidden) { setTalk(true); talkLoop(); }
        else openPanel();
    });
    // Other chat buttons on the page (the home page's bottom bar) open Fulla too.
    window.OzmanFulla = {open: openPanel, add: (lines) => { const n = addLines(lines); if (n) drawBasket(); return n; }, coach: runCoach};
    document.querySelectorAll('[data-open-fulla]').forEach((button) => button.addEventListener('click', (e) => { e.preventDefault(); e.stopPropagation(); if (panel.hidden) openPanel(); else panel.hidden = true; }));
    document.getElementById('ozFlyChat').addEventListener('click', () => { if (panel.hidden) openPanel(); else panel.hidden = true; });
    // "Order again" from the account page: the old order lands in Fulla's basket on its shop's page, ready to send.
    (() => {
        let handoff = null;
        try { handoff = JSON.parse(sessionStorage.getItem('ozFullaAdd') || 'null'); sessionStorage.removeItem('ozFullaAdd'); } catch (e) {}
        if (!handoff?.lines?.length || Date.now() - Number(handoff.at || 0) > 10 * 60 * 1000) return;
        const added = addLines(handoff.lines);
        if (!added) return;
        (async () => {
            if (!state) { try { await load(); } catch (e) {} }
            panel.hidden = false; basketBox.hidden = false; basketBtn.setAttribute('aria-expanded', 'true'); drawBasket();
            note(T.reordered + (handoff.skipped?.length ? ' ' + T.reorderSkipped.replace(':items', handoff.skipped.join('، ')) : ''));
        })();
    })();
    document.getElementById('ozFlyStop').addEventListener('click', () => setTalk(false));

    // 🤖 A conversation with Fulla, like the robot in the app: she listens, answers in her voice and does what was asked
    // (adds to her basket, opens pages, sends orders after a yes), then listens again until goodbye or a tap on 🤖.
    const talkBtn = document.getElementById('ozSaTalk');
    const GOODBYE = /(يعطيك العافي|خلص وقتي|مع السلام|مع السلامة|باي|\bbye\b|goodbye|להתראות|ביי)/i;
    let talking = false, stopTalk = null;
    const setTalk = (on) => {
        talking = on; talkBtn.classList.toggle('on', on); talkBtn.setAttribute('aria-pressed', String(on)); fly.classList.toggle('talking', on);
        if (on) hideHint();
        input.placeholder = on ? T.talkOn : @json(__('شو بتدوّر عليه؟'));
        document.getElementById('ozFlyStop').hidden = !on;
        if (!on) { stopTalk?.(); stopTalk = null; window.OzmanVoice?.stopSpeaking(); flyText(''); flyHome(); }
        else { showFly(true); panel.hidden = true; fab.hidden = true; }
    };
    // Ends the conversation with a line in her bubble that says why (it stays there until the next tap).
    const stopWith = (line) => { setTalk(false); flyText(line); note(line, 'oz-sa-error'); };
    async function talkLoop() {
        let quiet = 0, heardAudio = false;
        const mic = await window.OzmanVoice.micReady();
        if (!talking) return;
        if (mic === 'denied') { stopWith(T.micDenied); return; }
        if (mic === 'missing') { stopWith(T.micMissing); return; }
        while (talking) {
            let gotAudio = false, failure = '';
            const text = await new Promise((resolve) => {
                flyText(T.listening);
                stopTalk = window.OzmanVoice.listen({lang: voiceLang, onText: (t) => { input.value = t; flyText(`«${t}»`); },
                    onStatus: (status) => { if (status === 'audio' || status === 'speech') gotAudio = heardAudio = true; },
                    onError: (error) => { failure = error; resolve(''); },
                    onEnd: (t) => resolve(t)});
            });
            stopTalk = null; input.value = '';
            if (!talking) break;
            if (failure === 'not-allowed' || failure === 'service-not-allowed') { stopWith(T.micDenied); break; }
            if (failure === 'audio-capture') { stopWith(T.micMissing); break; }
            if (failure === 'network') { stopWith(T.speechNet); break; }
            if (!text.trim()) {
                // The browser never got sound from the mic: say so instead of listening on and on.
                if (!gotAudio && !heardAudio) { stopWith(T.micSilent); break; }
                // Quiet is fine: she keeps listening until the customer closes her (a word once, then silently).
                if (++quiet === 1) { flyText(T.stillHere); await new Promise((r) => setTimeout(r, 900)); }
                continue;
            }
            quiet = 0;
            const bye = GOODBYE.test(text);
            const next = await ask(text, {robot: true});
            if (bye) { setTalk(false); break; }
            if (next && talking) {
                // A new page: she carries on there after one tap (browsers want a tap before sound and the mic).
                try { sessionStorage.setItem('ozSaResume', String(Date.now())); } catch (e) {}
                window.location.assign(next);
                return;
            }
        }
    }
    if (window.OzmanVoice?.canListen && window.OzmanVoice?.playAudio) {
        talkBtn.hidden = false;
        talkBtn.addEventListener('click', () => {
            if (talking) { setTalk(false); return; }
            if (!state || input.disabled) return;
            stopListening?.();
            setTalk(true); talkLoop();
        });
    }
    // Back from a page she opened: she waits in the corner for one tap to carry on (browsers want a tap for sound and the mic).
    try {
        const resumeAt = Number(sessionStorage.getItem('ozSaResume') || 0);
        sessionStorage.removeItem('ozSaResume');
        if (resumeAt && Date.now() - resumeAt < 180000 && !talkBtn.hidden) {
            load().then(() => {
                if (!state?.enabled) return;
                showFly(true); fly.dataset.resume = '1'; flyText(T.tapMe);
            });
        }
    } catch (e) {}

    // From the start, Fulla floats in the corner instead of the round button (a short hello once per visit).
    fab.hidden = true; showFly(true);
    try {
        if (!sessionStorage.getItem('ozFlyHello') && !fly.dataset.resume) {
            sessionStorage.setItem('ozFlyHello', '1');
            setTimeout(() => { if (!talking && !fly.dataset.resume) { flyText(T.flyHello); setTimeout(() => { if (!talking && !fly.dataset.resume && flyBubble.textContent === T.flyHello) flyText(''); }, 5000); } }, 1500);
        }
    } catch (e) {}
    fab.addEventListener('click', () => { panel.hidden = false; fab.hidden = true; if (!state) load(); else input.focus(); });
    // Fulla floats instead of the round button, so it stays hidden; closing the panel brings her back.
    document.getElementById('ozSaClose').addEventListener('click', () => { panel.hidden = true; fab.hidden = true; });
    document.getElementById('ozSaReset').addEventListener('click', async () => {
        if (!state || busy) return;
        try { const data = await post(urls.reset); conversationId = data.conversation_id; usage(data.usage); welcome(); } catch (e) {}
    });
    form.addEventListener('submit', (e) => { e.preventDefault(); ask(); });
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && !panel.hidden) { panel.hidden = true; fab.hidden = true; } });
})();
</script>
@endif
