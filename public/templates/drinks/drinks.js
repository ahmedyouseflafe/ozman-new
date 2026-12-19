/* Ozman drinks: the sections of drinks, the nearest distributor, and (for a signed-in shop) the running order. */
(() => {
    const $ = (id) => document.getElementById(id);
    const data = JSON.parse($('dkData').textContent), T = data.t;
    const num = (n) => (Math.round(n * 100) / 100).toLocaleString('en-US', { maximumFractionDigits: 2 });

    // Sections of drinks.
    const tabs = [...document.querySelectorAll('[data-tab]')], shelves = [...document.querySelectorAll('[data-shelf]')];
    tabs.forEach((tab) => tab.addEventListener('click', () => {
        tabs.forEach((t) => { const on = t === tab; t.classList.toggle('on', on); t.setAttribute('aria-selected', on ? 'true' : 'false'); });
        shelves.forEach((s) => { s.hidden = s.dataset.shelf !== tab.dataset.tab; });
    }));

    // The hand at the foot of the opening leaves once the visitor moves.
    const hand = document.querySelector('.dk-hand');
    if (hand) addEventListener('scroll', () => hand.classList.toggle('gone', scrollY > 40), { passive: true });

    // Distributors, nearest first: only when the visitor asks and the browser has a position.
    const near = $('dkNear'), people = $('dkPeople');
    if (near && people && 'geolocation' in navigator && people.querySelector('[data-lat]')) {
        near.hidden = false;
        near.addEventListener('click', () => {
            near.disabled = true;
            navigator.geolocation.getCurrentPosition((pos) => {
                const rad = (d) => d * Math.PI / 180;
                const far = (el) => {
                    if (!el.dataset.lat) return Infinity;
                    const a = rad(el.dataset.lat - pos.coords.latitude), b = rad(el.dataset.lng - pos.coords.longitude);
                    const h = Math.sin(a / 2) ** 2 + Math.cos(rad(pos.coords.latitude)) * Math.cos(rad(el.dataset.lat)) * Math.sin(b / 2) ** 2;
                    return 6371 * 2 * Math.asin(Math.sqrt(h));
                };
                [...people.children].map((el) => [far(el), el]).sort((x, y) => x[0] - y[0]).forEach(([km, el]) => {
                    const tag = el.querySelector('[data-far]');
                    if (tag && km !== Infinity) { tag.textContent = `${km < 10 ? km.toFixed(1) : Math.round(km)} ${T.km}`; tag.hidden = false; }
                    people.append(el);
                });
                near.hidden = true;
            }, () => { near.disabled = false; }, { maximumAge: 600000, timeout: 10000 });
        });
    }

    if (!data.canOrder) return;

    // The running order: product → unit → quantity.
    const basket = new Map();
    const key = (id, unit) => `${id}:${unit}`;
    const bar = $('dkBar'), sheet = $('dkSheet');
    const lines = () => [...basket.values()].filter((l) => l.qty > 0);
    const paintBar = () => {
        const all = lines();
        bar.hidden = !all.length;
        document.body.classList.toggle('dk-has-order', all.length > 0);
        $('dkBarCount').textContent = all.length;
        $('dkBarTotal').textContent = num(all.reduce((sum, l) => sum + l.qty * l.price, 0));
    };
    document.querySelectorAll('[data-step]').forEach((step) => {
        const id = Number(step.closest('[data-product]').dataset.product), unit = step.dataset.unit, out = step.querySelector('output');
        const set = (qty) => {
            qty = Math.max(0, Math.min(9999, qty));
            basket.set(key(id, unit), { id, unit, qty, price: Number(step.dataset.price) });
            out.textContent = qty;
            step.classList.toggle('on', qty > 0);
            paintBar();
        };
        step.querySelector('[data-more]').addEventListener('click', () => set((basket.get(key(id, unit))?.qty || 0) + 1));
        step.querySelector('[data-less]').addEventListener('click', () => set((basket.get(key(id, unit))?.qty || 0) - 1));
        step._set = set;
    });

    const post = (url, body) => fetch(url, {
        method: 'POST', credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
        body: JSON.stringify(body),
    }).then(async (res) => { const json = await res.json().catch(() => ({})); if (!res.ok) throw new Error(json.message || T.failed); return json; });
    const items = () => lines().map((l) => ({ product_id: l.id, unit_key: l.unit, qty: l.qty }));

    const open = () => { sheet.hidden = false; document.documentElement.style.overflow = 'hidden'; };
    const close = () => { sheet.hidden = true; document.documentElement.style.overflow = ''; };
    sheet.addEventListener('click', (e) => { if (e.target === sheet || e.target.closest('[data-close]')) close(); });
    addEventListener('keydown', (e) => { if (e.key === 'Escape' && !sheet.hidden) close(); });

    $('dkReview').addEventListener('click', async () => {
        $('dkSheetOrder').hidden = false; $('dkSheetDone').hidden = true; $('dkError').hidden = true;
        const list = $('dkLines');
        list.replaceChildren(...lines().map((l) => {
            const li = document.createElement('li');
            const name = Object.assign(document.createElement('span'), { textContent: `${data.names[l.id] || ''} · ${T.unit[l.unit]} × ${l.qty}` });
            const sum = Object.assign(document.createElement('b'), { textContent: `${num(l.qty * l.price)} ₪` });
            li.append(name, sum);
            return li;
        }));
        $('dkSheetTotal').textContent = num(lines().reduce((s, l) => s + l.qty * l.price, 0));
        open();
        // The server's count is the one that holds.
        try { const q = await post(data.quote, { items: items() }); $('dkSheetTotal').textContent = num(q.total); } catch (err) { /* the page's own sum stays shown */ }
    });

    $('dkSend').addEventListener('click', async () => {
        const send = $('dkSend'), error = $('dkError');
        if (!lines().length) { error.textContent = T.empty; error.hidden = false; return; }
        send.disabled = true; send.textContent = T.sending; error.hidden = true;
        try {
            const done = await post(data.order, { items: items(), order_channel: 'whatsapp', visitor_type: 'merchant' });
            $('dkOrderNumber').textContent = done.order_number || '';
            $('dkSheetOrder').hidden = true; $('dkSheetDone').hidden = false;
            document.querySelectorAll('[data-step]').forEach((step) => step._set(0));
            basket.clear(); paintBar();
        } catch (err) {
            error.textContent = err.message || T.failed; error.hidden = false;
        } finally {
            send.disabled = false; send.textContent = T.send;
        }
    });
})();
