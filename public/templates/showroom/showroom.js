/* The "showroom" look of a furniture shop's page: the piece turns with the scroll, its measures are drawn on it,
   its colours can be tried, and one press puts it in the customer's room (or shows a code to scan on a computer). */
(() => {
    const store = document.getElementById('srData');
    if (!store) return;
    const { pieces: P, stage, t: T, rooms: ROOMS = {} } = JSON.parse(store.textContent);
    const $ = (id) => document.getElementById(id);
    const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const num = (v) => String(Math.round(Number(v) * 100) / 100);
    const money = (v) => num(v) + ' ₪';
    const chosen = {}; // piece id -> the colour the customer picked {variant, name}
    const colourOf = (piece) => chosen[piece.id] || piece.colours[0] || null;

    /* ---- small helpers ---- */
    let toastTimer;
    const toast = (text) => {
        const el = $('srToast');
        el.textContent = text;
        el.classList.add('on');
        clearTimeout(toastTimer);
        toastTimer = setTimeout(() => el.classList.remove('on'), 1900);
    };
    const layers = [...document.querySelectorAll('.sr-layer')];
    const lock = () => document.body.classList.toggle('sr-locked', layers.some((l) => !l.hidden));
    const open = (layer) => { layer.hidden = false; lock(); layer.querySelector('.sr-close')?.focus({ preventScroll: true }); };
    const close = (layer) => { layer.hidden = true; lock(); };
    layers.forEach((layer) => layer.addEventListener('click', (e) => { if (e.target === layer || e.target.closest('[data-close]')) close(layer); }));
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape') layers.filter((l) => !l.hidden).slice(-1).forEach(close); });

    /* A model made from a photo has no real size: scale it so it matches the size the shop wrote. */
    const fitSize = (viewer, size) => {
        // The viewer keeps the scale of the model before: work from this model's own size, whatever scale is on it now.
        const now = Number(String(viewer.scale || '1').split(' ')[0]) || 1;
        const box = viewer.getDimensions();
        const ratios = size ? [[size.w, box.x], [size.d, box.z], [size.h, box.y]].filter(([cm, m]) => cm && m > 0).map(([cm, m]) => cm / 100 / (m / now)) : [];
        const wanted = ratios.length ? ratios.reduce((a, b) => a + b, 0) / ratios.length : 1;
        const scale = Math.abs(wanted - 1) > 0.02 ? wanted : 1;
        if (Math.abs(scale - now) > 0.001) { viewer.scale = `${scale} ${scale} ${scale}`; viewer.updateFraming?.(); }
    };
    // True when the model that has just finished loading is this piece's (a model can finish after the customer moved on).
    const isLoaded = (event, piece) => {
        const url = event?.detail?.url;
        if (!url) return true;
        try { return new URL(url, location.href).href === new URL(piece.model, location.href).href; } catch (_) { return true; }
    };

    /* The piece's width, depth and height drawn on the piece itself, following it as it turns. */
    const NS = 'http://www.w3.org/2000/svg';
    const clearDots = (viewer) => viewer.querySelectorAll('[slot^="hotspot-sr-"]').forEach((dot) => dot.remove());
    const measures = (viewer, svg, piece) => {
        const c = viewer.getBoundingBoxCenter(), s = viewer.getDimensions();
        const x = s.x / 2, y = s.y / 2, z = s.z / 2;
        const corners = { a: [c.x - x, c.y - y, c.z + z], b: [c.x + x, c.y - y, c.z + z], c: [c.x + x, c.y - y, c.z - z], d: [c.x + x, c.y + y, c.z - z] };
        // The dots the lines hang on live in the viewer only while the measures are on screen: the viewer trips over
        // dots left in it when its model changes.
        const placeDots = () => {
            clearDots(viewer);
            Object.entries(corners).forEach(([name, at]) => {
                const dot = document.createElement('span');
                dot.slot = 'hotspot-sr-' + name;
                dot.dataset.position = at.join(' ');
                dot.dataset.normal = '0 1 0';
                viewer.appendChild(dot);
            });
        };
        const size = piece.size || {};
        const lines = [['a', 'b', T.w, size.w || s.x * 100], ['b', 'c', T.d, size.d || s.z * 100], ['c', 'd', T.h, size.h || s.y * 100]];
        svg.replaceChildren();
        const parts = lines.map(([from, to, label, cm]) => {
            const line = document.createElementNS(NS, 'line'), box = document.createElementNS(NS, 'rect'), text = document.createElementNS(NS, 'text');
            text.textContent = `${label} ${Math.round(cm)} ${T.cm}`;
            svg.append(line, box, text);
            return { from, to, line, box, text };
        });
        const dots = Object.keys(corners).map((name) => { const dot = document.createElementNS(NS, 'circle'); dot.setAttribute('r', 4); svg.append(dot); return { name, dot }; });
        let on = false, frame = 0;
        const at = (name) => viewer.queryHotspot('hotspot-sr-' + name)?.canvasPosition;
        const draw = () => {
            parts.forEach(({ from, to, line, box, text }) => {
                const p = at(from), q = at(to);
                if (!p || !q) return;
                line.setAttribute('x1', p.x); line.setAttribute('y1', p.y); line.setAttribute('x2', q.x); line.setAttribute('y2', q.y);
                const mx = (p.x + q.x) / 2, my = (p.y + q.y) / 2, w = text.getComputedTextLength() + 20;
                text.setAttribute('x', mx); text.setAttribute('y', my);
                box.setAttribute('x', mx - w / 2); box.setAttribute('y', my - 12); box.setAttribute('width', w); box.setAttribute('height', 24); box.setAttribute('rx', 12);
            });
            dots.forEach(({ name, dot }) => { const p = at(name); if (p) { dot.setAttribute('cx', p.x); dot.setAttribute('cy', p.y); } });
            if (on) frame = requestAnimationFrame(draw);
        };
        return {
            show(want) {
                if (want === on) return;
                on = want;
                svg.classList.toggle('on', on);
                cancelAnimationFrame(frame);
                if (on) { placeDots(); draw(); } else clearDots(viewer);
            },
            get on() { return on; },
        };
    };

    /* ---- the room view: the camera on a phone, a code to scan on a computer ---- */
    const roomView = (piece, viewer) => {
        if (viewer && viewer.canActivateAR) { viewer.activateAR(); return; }
        const colour = colourOf(piece);
        $('srQrCode').innerHTML = piece.qr || '';
        $('srQrName').textContent = piece.name;
        $('srQrLink').href = piece.ar + (colour ? '?color=' + encodeURIComponent(colour.variant) : '');
        open($('srQr'));
    };

    /* ---- basket ---- */
    const cart = [];
    const renderCart = () => {
        const total = cart.reduce((sum, x) => sum + x.price * x.qty, 0);
        $('cartCount').textContent = cart.reduce((sum, x) => sum + x.qty, 0);
        $('sheetTotal').textContent = money(total);
        const list = $('cartItems');
        list.replaceChildren();
        if (!cart.length) { const empty = document.createElement('p'); empty.className = 'sr-empty'; empty.textContent = T.empty; list.append(empty); return; }
        cart.forEach((line, index) => {
            const row = document.createElement('div');
            row.className = 'sr-row';
            const shot = line.image ? Object.assign(document.createElement('img'), { src: line.image, alt: '' }) : Object.assign(document.createElement('span'), { className: 'sr-noshot', textContent: line.name.slice(0, 1) });
            const words = document.createElement('div');
            const name = document.createElement('b'); name.textContent = line.name;
            const small = document.createElement('small'); small.textContent = [line.color, money(line.price)].filter(Boolean).join(' · ');
            words.append(name, small);
            const qty = document.createElement('div'); qty.className = 'sr-qty';
            const less = Object.assign(document.createElement('button'), { type: 'button', textContent: '−' }), more = Object.assign(document.createElement('button'), { type: 'button', textContent: '+' });
            const count = document.createElement('span'); count.textContent = line.qty;
            less.onclick = () => { line.qty -= 1; if (line.qty < 1) cart.splice(index, 1); renderCart(); };
            more.onclick = () => { line.qty += 1; renderCart(); };
            qty.append(less, count, more);
            row.append(shot, words, qty);
            list.append(row);
        });
    };
    const add = (piece) => {
        const colour = colourOf(piece)?.name || null;
        const old = cart.find((x) => x.id === piece.id && x.color === colour);
        if (old) old.qty += 1;
        else cart.push({ id: piece.id, name: piece.name, price: piece.price, qty: 1, color: colour, image: piece.image });
        renderCart();
        const button = $('cartButton');
        button.classList.remove('pop'); void button.offsetWidth; button.classList.add('pop');
        toast(`${T.added}: ${piece.name}`);
    };
    $('cartButton').onclick = () => { renderCart(); open($('cartLayer')); };
    $('sendOrder').onclick = () => {
        if (!cart.length) return;
        const name = $('customerName').value.trim(), phone = $('customerPhone').value.trim();
        if (!name || !phone) { toast(T.need); (name ? $('customerPhone') : $('customerName')).focus(); return; }
        window.OzmanSaveCatalogOrder?.(cart, name, phone, $('sendOrder'));
    };

    /* ---- colours ---- */
    const paintSwatches = (group, piece, viewer) => {
        group.querySelectorAll('[data-colour]').forEach((button) => {
            button.onclick = () => {
                chosen[piece.id] = { variant: button.dataset.colour, name: button.dataset.colourName };
                document.querySelectorAll(`[data-piece="${piece.id}"] [data-colour], #srSheetColours [data-colour]`).forEach((b) => {
                    if (b.closest('#srSheetColours') && sheetPiece !== piece) return;
                    b.classList.toggle('on', b.dataset.colour === button.dataset.colour);
                });
                document.querySelectorAll(`[data-piece="${piece.id}"] [data-colour-label]`).forEach((l) => { l.textContent = button.dataset.colourName; });
                if (group.id === 'srSheetColours') group.querySelector('span').textContent = button.dataset.colourName;
                const target = viewer();
                if (target) target.variantName = button.dataset.colour;
            };
        });
    };

    /* ---- one piece up close ---- */
    const sheet = $('srSheet'), sheetViewer = $('srSheetModel'), sheetLines = sheet.querySelector('.sr-lines'), sheetPhoto = $('srSheetPhoto');
    let sheetPiece = null, sheetMeasures = null;
    sheetViewer.addEventListener('load', (event) => {
        if (!sheetPiece || !isLoaded(event, sheetPiece)) return;
        fitSize(sheetViewer, sheetPiece.size);
        const colour = colourOf(sheetPiece);
        if (colour) sheetViewer.variantName = colour.variant;
        sheetMeasures = measures(sheetViewer, sheetLines, sheetPiece);
        $('srSheetMeasures').hidden = false;
    });
    $('srSheetMeasures').onclick = () => {
        if (!sheetMeasures) return;
        sheetMeasures.show(!sheetMeasures.on);
        $('srSheetMeasures').classList.toggle('on', sheetMeasures.on);
        // Step back while the measures are drawn, so the whole box of the piece is in view.
        const orbit = sheetViewer.getCameraOrbit();
        sheetViewer.cameraOrbit = `${orbit.theta}rad ${orbit.phi}rad ${sheetMeasures.on ? 140 : 105}%`;
    };
    const openPiece = (piece) => {
        sheetPiece = piece;
        sheetMeasures?.show(false);
        sheetMeasures = null;
        $('srSheetMeasures').hidden = true; $('srSheetMeasures').classList.remove('on');
        $('srSheetName').textContent = piece.name;
        const roomName = ROOMS[piece.room] || '';
        $('srSheetRoom').textContent = roomName; $('srSheetRoom').hidden = !roomName;
        // Up to four other pieces of the same room, to move on from here.
        const others = Object.values(P).filter((o) => o.id !== piece.id && o.room === piece.room && o.image).slice(0, 4);
        $('srSheetMore').hidden = !others.length;
        $('srSheetMoreList').replaceChildren(...others.map((o) => {
            const b = Object.assign(document.createElement('button'), { type: 'button' });
            const img = Object.assign(document.createElement('img'), { src: o.image, alt: '', loading: 'lazy' });
            const name = Object.assign(document.createElement('span'), { textContent: o.name });
            const price = Object.assign(document.createElement('b'), { textContent: `${num(o.price)} ₪` });
            b.append(img, name, price);
            b.onclick = () => { openPiece(o); sheet.querySelector('.sr-sheet').scrollTo({ top: 0 }); };
            return b;
        }));
        sheet.querySelector('.sr-sheet').classList.toggle('is-photo', !piece.model);
        // With no room view to offer, adding to the basket is the one main action.
        $('srSheetAdd').classList.toggle('sr-ghost', !!piece.model);
        $('srSheetPrice').innerHTML = '';
        $('srSheetPrice').append(num(piece.price) + ' ', Object.assign(document.createElement('small'), { textContent: '₪' }));
        if (piece.was) $('srSheetPrice').append(Object.assign(document.createElement('s'), { textContent: num(piece.was) }));
        $('srSheetWords').textContent = piece.words || '';
        const facts = $('srSheetFacts');
        facts.replaceChildren();
        const fact = (label, value) => { const wrap = document.createElement('div'), dt = document.createElement('dt'), dd = document.createElement('dd'); dt.textContent = label; dd.textContent = value; wrap.append(dt, dd); facts.append(wrap); };
        if (piece.size) [['w', T.w], ['d', T.d], ['h', T.h]].forEach(([key, label]) => { if (piece.size[key]) fact(label, `${num(piece.size[key])} ${T.cm}`); });
        if (piece.material) fact(T.material, piece.material);
        const colours = $('srSheetColours');
        colours.replaceChildren();
        colours.hidden = !piece.colours.length;
        if (piece.colours.length) {
            const now = colourOf(piece);
            piece.colours.forEach((c) => {
                const b = Object.assign(document.createElement('button'), { type: 'button' });
                b.dataset.colour = c.variant; b.dataset.colourName = c.name || c.variant; b.style.setProperty('--c', c.hex || '#999'); b.setAttribute('aria-label', c.name || c.variant);
                b.classList.toggle('on', c.variant === now.variant);
                colours.append(b);
            });
            colours.append(Object.assign(document.createElement('span'), { textContent: now.name || now.variant }));
            paintSwatches(colours, piece, () => sheetViewer);
        }
        $('srFit').hidden = !(piece.size && piece.size.w);
        $('srFitInput').value = ''; $('srFitResult').textContent = ''; $('srFitResult').className = '';
        $('srSheetAr').hidden = !piece.model;
        sheetViewer.hidden = !piece.model;
        sheetPhoto.hidden = !!piece.model || !piece.image;
        if (piece.model) { sheetViewer.poster = piece.image || ''; if (sheetViewer.src !== piece.model) { clearDots(sheetViewer); sheetViewer.src = piece.model; } else sheetViewer.dispatchEvent(new Event('load')); }
        else if (piece.image) sheetPhoto.src = piece.image;
        open(sheet);
    };
    $('srSheetAr').onclick = () => sheetPiece && roomView(sheetPiece, sheetViewer);
    $('srSheetAdd').onclick = () => { if (sheetPiece) { add(sheetPiece); close(sheet); } };
    $('srFit').addEventListener('submit', (e) => e.preventDefault());
    $('srFitInput').addEventListener('input', () => {
        const wall = Number($('srFitInput').value), out = $('srFitResult');
        if (!sheetPiece || !wall) { out.textContent = ''; out.className = ''; return; }
        const spare = Math.round(wall - sheetPiece.size.w);
        out.textContent = (spare >= 0 ? T.fitYes : T.fitNo).replace(':n', Math.abs(spare));
        out.className = spare >= 0 ? 'yes' : 'no';
    });

    /* ---- the show ---- */
    const show = $('srShow');
    let showViewer = null;
    if (show && !reduced) {
        const viewer = showViewer = $('srModel'), svg = show.querySelector('.sr-lines');
        const chapters = [...show.querySelectorAll('.sr-chapter')], dots = [...show.querySelectorAll('.sr-dots li')];
        let chapter = 0, shown = 0, drawn = null, ready = false, queued = false;
        const wait = $('srWait');
        let distance = 4;
        // How far the camera stands so the piece's whole box fits the stage, whatever the stage's shape (wide or tall).
        const stand = () => {
            const size = viewer.getDimensions(), box = viewer.getBoundingClientRect();
            const reach = Math.hypot(size.x, size.y, size.z) / 2, up = 26 * Math.PI / 180;
            const across = 2 * Math.atan(Math.tan(up / 2) * (box.width / Math.max(1, box.height)));
            if (reach > 0) distance = Math.round(reach / Math.sin(Math.min(up, across) / 2) * 1.08 * 100) / 100;
        };
        const pieceAt = (i) => P[stage[i]];
        const setPiece = (i) => {
            if (i === shown) return;
            shown = i; ready = false;
            drawn?.show(false);
            const piece = pieceAt(i);
            if (piece.image) { wait.src = piece.image; viewer.parentElement.classList.add('is-waiting'); }
            viewer.alt = piece.name;
            drawn = null;
            clearDots(viewer);
            viewer.src = piece.model;
        };
        // The piece on the stage is ready: its size, colour, measures and the camera's distance are set from it.
        const settle = () => {
            const piece = pieceAt(shown);
            fitSize(viewer, piece.size);
            const colour = colourOf(piece);
            if (colour) viewer.variantName = colour.variant;
            stand();
            drawn = measures(viewer, svg, piece);
            ready = true;
            viewer.parentElement.classList.remove('is-waiting');
            tick();
            // The next piece's model, fetched ahead so the change is not a wait.
            const next = pieceAt(shown + 1);
            if (next && !document.querySelector(`link[href="${next.model}"]`)) document.head.append(Object.assign(document.createElement('link'), { rel: 'prefetch', href: next.model, as: 'fetch', crossOrigin: 'anonymous' }));
        };
        // The viewer's own "loaded" event can belong to a model the customer has already scrolled past, and after quick
        // changes it may not come at all; so the stage is checked a few times a second until the piece on it is this one.
        // It is also checked after that: the viewer can say "loaded" a moment before the new model's size is in, so when
        // the size on the stage changes, the piece is settled again (distance, measures) from the size that is really there.
        let steady = 0, askedFor = '', settledSize = '';
        const sizeNow = () => { const d = viewer.getDimensions(); return [d.x, d.y, d.z].map((n) => n.toFixed(3)).join('|'); };
        setInterval(() => {
            const piece = pieceAt(shown);
            const there = viewer.loaded && viewer.src === piece.model && askedFor === piece.model;
            askedFor = piece.model;
            if (!there) { steady = 0; return; }
            if (!ready) { if (++steady >= 2) { settle(); settledSize = sizeNow(); } return; }
            if (sizeNow() !== settledSize) { const measuring = drawn?.on; drawn?.show(false); settle(); settledSize = sizeNow(); if (measuring) tick(); }
        }, 220);
        const tick = () => {
            queued = false;
            const rect = show.getBoundingClientRect(), room = rect.height - window.innerHeight;
            const progress = Math.min(Math.max(-rect.top / room, 0), 1) * chapters.length;
            const index = Math.min(chapters.length - 1, Math.floor(progress)), within = progress - index;
            if (index !== chapter) {
                chapter = index;
                chapters.forEach((c, i) => c.classList.toggle('on', i === index));
                dots.forEach((d, i) => d.classList.toggle('on', i === index));
                setPiece(Math.max(0, index - 1));
            }
            const measuring = index > 0 && within > 0.34 && within < 0.86;
            // The front turns a little; then every piece makes one full turn over its screen, and holds still, seen from
            // its front corner and a little from above, while its measures are drawn.
            const turn = index === 0 ? within * 55 : 55 + (index - 1) * 360 + (within < 0.34 ? within / 0.34 * 235 : within > 0.86 ? 235 + (within - 0.86) / 0.14 * 125 : 235);
            // One distance for the whole show, worked out from the piece's own size: the whole piece is always in view.
            viewer.cameraOrbit = `${-35 - turn}deg 72deg ${distance}m`;
            if (ready) drawn?.show(measuring);
            show.classList.toggle('is-moving', progress > 0.04);
            const inShow = rect.bottom > window.innerHeight * 0.6;
            if (inShow !== document.body.classList.contains('sr-in-show')) {
                document.body.classList.toggle('sr-in-show', inShow);
                // On a phone the assistant's robot rests beside the piece, not on the words; back in its corner after the show.
                // On a phone the assistant's robot rests in the top corner over the piece, small, not on the words; back in its corner after the show.
                if (inShow) { document.body.dataset.flyPhoneTop = '0.092'; document.body.dataset.flyPhoneSide = 'right'; } else { delete document.body.dataset.flyPhoneTop; delete document.body.dataset.flyPhoneSide; }
                window.dispatchEvent(new Event('resize'));
            }
        };
        const onScroll = () => { if (!queued) { queued = true; requestAnimationFrame(tick); } };
        window.addEventListener('scroll', onScroll, { passive: true });
        window.addEventListener('resize', () => { if (ready) stand(); onScroll(); });
        show.querySelectorAll('.sr-chapter[data-piece]').forEach((el) => paintSwatches(el, P[el.dataset.piece], () => (pieceAt(shown).id === P[el.dataset.piece].id ? viewer : null)));
        tick();
    } else if (show) {
        document.body.classList.add('sr-static');
    }

    /* ---- every button on the page ---- */
    document.addEventListener('click', (e) => {
        const ar = e.target.closest('[data-ar]');
        if (ar) { const piece = P[ar.dataset.ar]; roomView(piece, showViewer && showViewer.src === piece.model ? showViewer : null); return; }
        const plus = e.target.closest('[data-add]');
        if (plus) { add(P[plus.dataset.add]); return; }
        const more = e.target.closest('[data-open]');
        if (more) { openPiece(P[more.dataset.open]); return; }
        const room = e.target.closest('.sr-rooms [data-room]');
        if (room) {
            document.querySelectorAll('.sr-rooms [data-room]').forEach((b) => b.classList.toggle('on', b === room));
            document.querySelectorAll('.sr-card').forEach((card) => { card.hidden = room.dataset.room !== 'all' && card.dataset.room !== room.dataset.room; });
        }
    });
    // The page's first-visit boxes (the assistant's hello, the offers prompt) wait until the customer is past the show.
    const passed = () => { if (window.OzmanShowcasePassed) return; window.OzmanShowcasePassed = true; window.dispatchEvent(new Event('ozman:showcase-passed')); };
    const catalogue = $('srCatalog');
    if ((show || document.querySelector('#stStory')) && catalogue && 'IntersectionObserver' in window) new IntersectionObserver((entries) => { if (entries.some((entry) => entry.isIntersecting)) passed(); }, { rootMargin: '0px 0px -30% 0px' }).observe(catalogue);
    else passed();
    // The shopping assistant wants to show a piece or this shop: it happens here, on this page, so the page does not
    // load again (after a load the browser wants a tap before she can listen again).
    window.addEventListener('ozfulla:open', (e) => {
        const want = e.detail || {};
        let path = '';
        try { path = want.url ? new URL(want.url, location.href).pathname : ''; } catch (_) {}
        const id = want.product?.id || (want.url && new URL(want.url, location.href).searchParams.get('product'));
        if (id && P[id]) { e.preventDefault(); openPiece(P[id]); return; }
        if (path && path === location.pathname) { e.preventDefault(); if (want.page !== 'product') catalogue?.scrollIntoView({ behavior: 'smooth' }); }
    });
    // For the page's other scripts.
    window.OzShowroom = { pieces: P, add, openPiece, money, toast };
    window.dispatchEvent(new Event('ozshowroom:ready'));
    const bar = $('srBar');
    const shade = () => bar.classList.toggle('is-down', window.scrollY > 12);
    window.addEventListener('scroll', shade, { passive: true });
    shade();
    renderCart();
})();
