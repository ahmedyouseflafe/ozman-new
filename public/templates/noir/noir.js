/*
 * The "noir" look of a restaurant's page: the showcase at the top (front/templates/restaurant_noir.blade.php).
 * The screen stays put while the customer scrolls; each chosen meal gets its stretch of the way. A meal with
 * confirmed parts is put together in 3D, part by part, as the scroll goes (meal-builder.js does the drawing);
 * a meal with only a photo eases in. With reduced motion nothing here runs and the meals are a plain list.
 */
(() => {
    const root = document.getElementById('nxShow');
    if (!root) return;
    const chapters = [...root.querySelectorAll('[data-nx-ch]')];
    const dots = [...root.querySelectorAll('.nx-dots [data-nx-go]')];
    const clamp = (v) => Math.max(0, Math.min(1, v));
    const smooth = (v) => { v = clamp(v); return v * v * (3 - 2 * v); };

    // The order button and the buttons under each meal work in every mode.
    const count = root.querySelector('[data-nx-count]');
    const pageCount = document.getElementById('cartCount');
    if (count && pageCount) {
        const mirror = () => {
            const filled = Number(pageCount.textContent) > 0;
            count.textContent = pageCount.textContent; count.classList.toggle('has', filled);
            document.body.classList.toggle('nx-cart-empty', !filled);
        };
        new MutationObserver(mirror).observe(pageCount, { childList: true, characterData: true, subtree: true });
        mirror();
    }
    // The page's first-visit boxes (welcome form, offers prompt) wait until the customer is past the showcase,
    // so nothing covers it; they are told once, here.
    let wasPassed = false;
    const passed = () => { if (wasPassed) return; wasPassed = true; window.OzmanShowcasePassed = true; window.dispatchEvent(new Event('ozman:showcase-passed')); };
    const menu = document.getElementById('nxMenu');
    if (menu) new IntersectionObserver((entries) => { if (entries.some((entry) => entry.isIntersecting)) passed(); }, { rootMargin: '0px 0px -30% 0px' }).observe(menu);
    else passed();
    const travel = () => root.offsetHeight - window.innerHeight;
    const top = () => root.getBoundingClientRect().top + window.scrollY;
    const scrollTo = (y) => {
        if (window.OzMotion && window.OzMotion.lenis) window.OzMotion.lenis.scrollTo(y, { duration: 1.1 });
        else window.scrollTo({ top: y, behavior: 'smooth' });
    };
    root.addEventListener('click', (event) => {
        const add = event.target.closest('[data-nx-add]');
        if (add) {
            // A customer the restaurant does not know yet gives their details first (the page's own welcome form,
            // which this look holds back while the showcase is on screen); the meal opens once that is done.
            const known = !window.OzmanRestaurantCustomer || window.OzmanRestaurantCustomer.token();
            if (known) { window.OzRestaurant?.open(add.dataset.nxAdd); return; }
            document.addEventListener('restaurant:registered', () => window.OzRestaurant?.open(add.dataset.nxAdd), { once: true });
            window.dispatchEvent(new Event('ozman:showcase-order'));
            return;
        }
        if (event.target.closest('[data-nx-cart]')) { document.getElementById('mobileCart')?.click(); return; }
        if (event.target.closest('a[href="#nxMenu"]')) passed();
        const go = event.target.closest('[data-nx-go]');
        if (go) scrollTo(top() + travel() * ((Number(go.dataset.nxGo) + 0.55) / chapters.length));
    });

    if (!chapters.length || window.matchMedia('(prefers-reduced-motion: reduce)').matches) { passed(); return; }
    root.classList.add('nx-live');

    const stage3d = document.getElementById('nx3d');
    const photo = document.getElementById('nxPhoto');
    document.querySelectorAll('[data-nx-ch][data-image]').forEach(ch => { if (ch.dataset.image) new Image().src = ch.dataset.image; });
    document.querySelectorAll('[data-nx-ch][data-layers]').forEach(ch => { try { JSON.parse(ch.dataset.layers).layers.forEach(l => { new Image().src = l.src; }); } catch (_) {} });
    const layersBox = document.getElementById('nxLayers');
    const front = document.getElementById('nxHero');
    const partsList = document.getElementById('nxParts');
    const visual = root.querySelector('.nx-visual');
    const hint = root.querySelector('.nx-hint');
    // The disc behind the meal takes a colour from what is in it.
    // Warm colours first: a meal's cheese or tomato suits the paper better than its lettuce.
    const TINT = [['cheese', '#f0b93a'], ['tomato', '#e4573d'], ['chicken', '#e2a55a'], ['fish', '#f0a07c'], ['fries', '#f0c04b'], ['egg', '#f5d76e'], ['corn', '#f0cf4a'],
        ['falafel', '#b98a4a'], ['fruit', '#e86a84'], ['cream', '#f3dfc0'], ['patty', '#c98a5a'], ['pepper', '#8fb46a'], ['lettuce', '#9fbf6a'], ['salad', '#9fbf6a'], ['pickle', '#a9b860']];
    const tintOf = (meal) => { const layers = (meal?.parts || []).map((part) => part.layer); return (TINT.find(([layer]) => layers.includes(layer)) || [0, '#e2c48f'])[1]; };

    let current = -1, view = null, items = [], mode = 'none', pieces = [];
    const clear = () => { view?.destroy(); view = null; items = []; if (partsList) partsList.innerHTML = ''; if (stage3d) stage3d.innerHTML = ''; };
    const mount = (chapter) => {
        clear();
        pieces = [];
        let meal = null;
        try { meal = JSON.parse(chapter.dataset.meal || 'null'); } catch (_) {}
        const image = chapter.dataset.image || '';
        visual?.style.setProperty('--nx-tint', tintOf(meal));
        mode = 'none';
        // The shop's front: its own picture or video, else its meals' photos as plates.
        if (chapter.hasAttribute('data-front')) {
            if (front && front.firstElementChild) mode = 'front';
            visual?.style.setProperty('--nx-tint', '#e2c48f');
        }
        // Best of all: the meal's photo cut into its parts. The bottom one is there from the start, and the rest
        // drop onto it one after the other as the page moves (see draw).
        let cut = null;
        try { cut = JSON.parse(chapter.dataset.layers || 'null'); } catch (_) {}
        const frame = layersBox?.firstElementChild, stack = frame?.querySelector('.nx-pieces'), whole = frame?.querySelector('.nx-whole');
        if (stack) stack.innerHTML = '';
        frame?.classList.remove('done');
        if (whole) whole.hidden = true;
        if (cut?.layers?.length && stack) {
            frame.style.setProperty('--r', String(cut.ratio || 1));
            frame.style.setProperty('--press', String(cut.press || 1));
            // The meal's real photo takes over once the last part has landed: the parts are pressed down into it.
            if (whole && cut.whole?.src) {
                whole.src = cut.whole.src; whole.hidden = false;
                whole.style.cssText = `left:${cut.whole.x * 100}%;top:${cut.whole.y * 100}%;width:${cut.whole.w * 100}%;height:${cut.whole.h * 100}%`;
            }
            frame.style.setProperty('--lift', ((cut.lift || 0) * -100).toFixed(2) + '%');
            cut.layers.forEach((layer, index) => {
                const img = new Image();
                img.alt = ''; img.decoding = 'async'; img.src = layer.src;
                img.style.cssText = `left:${layer.x * 100}%;top:${layer.y * 100}%;width:${layer.w * 100}%;height:${layer.h * 100}%;--d:${(layer.dy / layer.h * 100).toFixed(2)}%`;
                // The order parts land in is not always the order they are painted in (lettuce lands before the chicken that sits behind its leaves).
                img.nxOrder = layer.order ?? index;
                if (img.nxOrder >= (cut.base || 1)) img.style.opacity = '0';
                stack.append(img);
                pieces.push(img);
            });
            pieces.base = cut.base || 1;
            mode = 'layers';
        }
        // Then the meal's own photo: it is the real thing. Without one, the meal is put together in 3D from its parts.
        if (mode === 'none' && image && photo) {
            // The old meal's picture never stays under the new meal's name: it is hidden until the new one has arrived.
            if (photo.getAttribute('src') !== image) { photo.classList.add('wait'); photo.src = image; }
            mode = 'photo';
        }
        if (mode === 'none' && meal?.parts?.length && window.OzmanMeal && stage3d) {
            view = window.OzmanMeal.mount(stage3d, { shape: meal.shape, parts: meal.parts, locked: true, assemble: true, height: stage3d.clientHeight || 420 });
            if (stage3d.querySelector('canvas')) {
                mode = '3d';
                // Named in the order they land: the bottom of a burger first.
                items = view.order().map((name) => { const li = document.createElement('li'); li.textContent = name; partsList.append(li); return li; });
            } else { view.destroy(); view = null; }
        }
        if (photo) photo.hidden = mode !== 'photo';
        if (front) front.hidden = mode !== 'front';
        visual?.classList.toggle('is-front', mode === 'front');
        if (layersBox) layersBox.hidden = mode !== 'layers';
        if (stage3d) stage3d.hidden = mode !== '3d';
        if (partsList) partsList.hidden = mode !== '3d';
        visual?.classList.toggle('is-empty', mode === 'none');
    };
    // A photo on a white studio background sits on the page like a cut-out; any other photo keeps its frame.
    photo?.addEventListener('load', () => {
        photo.classList.remove('wait');
        try {
            const c = document.createElement('canvas'); c.width = c.height = 24;
            const g = c.getContext('2d', { willReadFrequently: true }); g.drawImage(photo, 0, 0, 24, 24);
            const d = g.getImageData(0, 0, 24, 24).data;
            const light = [[0, 0], [23, 0], [0, 23], [23, 23], [12, 0], [0, 12], [23, 12]].every(([x, y]) => { const i = (y * 24 + x) * 4; return d[i] > 238 && d[i + 1] > 238 && d[i + 2] > 238; });
            photo.classList.toggle('cut', light);
            // The disc behind it takes the photo's own colour (the middle of the picture, where the meal is).
            let r = 0, gr = 0, b = 0, n = 0;
            for (let y = 7; y < 17; y++) for (let x = 7; x < 17; x++) {
                const i = (y * 24 + x) * 4, max = Math.max(d[i], d[i + 1], d[i + 2]), min = Math.min(d[i], d[i + 1], d[i + 2]);
                if (max - min > 40) { r += d[i]; gr += d[i + 1]; b += d[i + 2]; n++; }
            }
            if (n > 8) { const tint = `rgb(${Math.round(r / n)}, ${Math.round(gr / n)}, ${Math.round(b / n)})`; visual?.style.setProperty('--nx-tint', tint); pin?.style.setProperty('--nx-tint', tint); }
        } catch (_) { photo.classList.remove('cut'); }
    });

    // The headline is as large as its column allows: a long phrase is set smaller so it stays on its lines.
    const fit = (chapter) => {
        const title = chapter.querySelector('.nx-title');
        if (!title) return;
        title.style.fontSize = '';
        const room = chapter.clientWidth;
        let size = parseFloat(getComputedStyle(title).fontSize), guard = 0;
        while (title.scrollWidth > room + 1 && size > 34 && guard++ < 30) { size *= 0.95; title.style.fontSize = size + 'px'; }
    };
    const pin = root.querySelector('.nx-pin');
    const show = (index) => {
        current = index;
        // Meals already passed leave upwards, the ones to come wait below: the words move the way the page does.
        chapters.forEach((chapter, i) => { chapter.classList.toggle('on', i === index); chapter.classList.toggle('past', i < index); });
        fit(chapters[index]);
        dots.forEach((dot, i) => { dot.classList.toggle('on', i === index); dot.setAttribute('aria-selected', String(i === index)); });
        mount(chapters[index]);
        // The paper takes a breath of the meal's colour.
        pin?.style.setProperty('--nx-tint', visual ? getComputedStyle(visual).getPropertyValue('--nx-tint').trim() || '#e2c48f' : '#e2c48f');
    };

    // The page's scroll is followed softly (a wheel moves in steps, a finger lets go): what is drawn eases after it,
    // so the meal is put together in one flowing move. The loop only runs while the showcase is on screen.
    let shown = null, running = false, onScreen = true;
    const target = () => { const way = travel(); return way > 0 ? clamp((window.scrollY - top()) / way) : 0; };
    const draw = () => {
        const goal = target();
        if (shown == null) shown = goal;
        const before = shown;
        shown += (goal - shown) * 0.085;
        if (Math.abs(goal - shown) < 0.0004) shown = goal;
        const at = Math.min(chapters.length - 1, Math.floor(shown * chapters.length));
        const t = clamp(shown * chapters.length - at);
        if (at !== current) show(at);
        // Each meal: rises in, is put together, stays whole for a moment, and lifts away (the last one stays).
        const built = smooth((t - 0.1) / 0.6);
        const last = at === chapters.length - 1;
        const enter = at === 0 ? 1 : smooth(t / 0.12);
        const leave = last ? 0 : smooth((t - 0.9) / 0.1);
        if (visual) {
            visual.style.opacity = String(Math.min(enter, 1 - leave));
            visual.style.transform = `translate3d(0, ${((1 - enter) * 40 - leave * 40).toFixed(1)}px, 0) scale(${(0.93 + 0.07 * enter - 0.06 * leave).toFixed(3)})`;
            visual.style.setProperty('--nx-p', built.toFixed(3));
        }
        if (mode === 'layers' && pieces.length) {
            // One part at a time falls from above and lands on the ones before it: it speeds up on the way down
            // and gives a little when it lands. The first parts (the meal's base) are in place from the start.
            // The fall is the scroll itself: each part has its own stretch of the way, so the parts come down as
            // fast or as slowly as the page is moved, and go back up when it is moved back.
            const base = Math.max(1, Math.min(pieces.length - 1, pieces.base || 1)), n = pieces.length - base;
            const due = clamp((t - 0.04) / 0.74) * (n + 0.3), fall = (pieces[0].parentElement?.clientHeight || 400) * 0.5;
            let landed = true;
            pieces.forEach((img) => {
                const i = img.nxOrder;
                const raw = i < base ? 2 : due - (i - base), q = clamp(raw);
                img.nxQ = q;
                if (raw < 1.15) landed = false;
                const give = raw > 1 && raw < 1.3 ? Math.sin((raw - 1) / 0.3 * Math.PI) * 0.07 : 0;
                img.style.opacity = String(clamp(q * 3.5));
                img.style.transform = `translate3d(0, calc(var(--d) - ${((1 - q * q) * fall).toFixed(1)}px), 0) scale(${(1 + give * 0.6).toFixed(3)}, ${(1 - give).toFixed(3)})`;
            });
            pieces[0].parentElement?.parentElement?.classList.toggle('done', landed);
        }
        if (mode === '3d' && view) {
            view.assemble(built);
            // The meal turns as the page moves, on top of its own slow turn.
            view.turn((shown - before) * chapters.length * 1.5);
            const n = items.length;
            items.forEach((li, i) => li.classList.toggle('in', built * (n + 0.5) - i > 0.6));
        }
        pin?.classList.toggle('nx-end', last && t > 0.8);
        if (hint) hint.classList.toggle('off', shown > 0.012);
        return shown !== goal;
    };
    const loop = () => {
        const moving = draw();
        if (onScreen && (moving || mode === '3d')) requestAnimationFrame(loop); else running = false;
    };
    const queue = () => { if (!running) { running = true; requestAnimationFrame(loop); } };
    window.addEventListener('scroll', queue, { passive: true });
    window.addEventListener('resize', () => { if (current >= 0) fit(chapters[current]); queue(); });
    new IntersectionObserver(([entry]) => { onScreen = entry.isIntersecting; document.body.classList.toggle('nx-in-show', onScreen); if (onScreen) queue(); }).observe(root);
    // With a mouse the meal leans a little towards the pointer.
    if (window.matchMedia('(hover: hover) and (pointer: fine)').matches) {
        pin?.addEventListener('pointermove', (event) => {
            const box = pin.getBoundingClientRect();
            const x = (event.clientX - box.left) / box.width - 0.5, y = (event.clientY - box.top) / box.height - 0.5;
            view?.tilt(y * 0.12, -x * 0.09);
            pin.style.setProperty('--nx-mx', x.toFixed(3)); pin.style.setProperty('--nx-my', y.toFixed(3));
        });
        pin?.addEventListener('pointerleave', () => { view?.tilt(0, 0); pin.style.setProperty('--nx-mx', '0'); pin.style.setProperty('--nx-my', '0'); });
    }
    // The 3D drawing loads as a module after this file: once it is there, the current meal is drawn again in 3D.
    if (!window.OzmanMeal) window.addEventListener('ozmeal:ready', () => { current = -1; queue(); }, { once: true });
    queue();
})();
