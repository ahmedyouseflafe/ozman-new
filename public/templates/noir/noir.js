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
    const dots = [...root.querySelectorAll('[data-nx-go]')];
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
    const travel = () => root.offsetHeight - window.innerHeight;
    const top = () => root.getBoundingClientRect().top + window.scrollY;
    const scrollTo = (y) => {
        if (window.OzMotion && window.OzMotion.lenis) window.OzMotion.lenis.scrollTo(y, { duration: 1.1 });
        else window.scrollTo({ top: y, behavior: 'smooth' });
    };
    root.addEventListener('click', (event) => {
        const add = event.target.closest('[data-nx-add]');
        if (add) { window.OzRestaurant?.open(add.dataset.nxAdd); return; }
        if (event.target.closest('[data-nx-cart]')) { document.getElementById('mobileCart')?.click(); return; }
        const go = event.target.closest('[data-nx-go]');
        if (go) scrollTo(top() + travel() * ((Number(go.dataset.nxGo) + 0.55) / chapters.length));
    });

    if (!chapters.length || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
    root.classList.add('nx-live');

    const stage3d = document.getElementById('nx3d');
    const photo = document.getElementById('nxPhoto');
    const partsList = document.getElementById('nxParts');
    const visual = root.querySelector('.nx-visual');
    const hint = root.querySelector('.nx-hint');
    // The disc behind the meal takes a colour from what is in it.
    const TINT = { cheese: '#f0b93a', tomato: '#e4573d', lettuce: '#86b454', salad: '#86b454', fish: '#f0a07c', chicken: '#e2a55a', falafel: '#b98a4a',
        fruit: '#e86a84', cream: '#f3dfc0', pepper: '#6aa84f', corn: '#f0cf4a', fries: '#f0c04b', egg: '#f5d76e', pickle: '#9bb04a' };
    const tintOf = (meal) => { for (const part of meal?.parts || []) if (TINT[part.layer]) return TINT[part.layer]; return '#e2c48f'; };

    let current = -1, view = null, items = [], mode = 'none';
    const clear = () => { view?.destroy(); view = null; items = []; if (partsList) partsList.innerHTML = ''; if (stage3d) stage3d.innerHTML = ''; };
    const mount = (chapter) => {
        clear();
        let meal = null;
        try { meal = JSON.parse(chapter.dataset.meal || 'null'); } catch (_) {}
        const image = chapter.dataset.image || '';
        visual?.style.setProperty('--nx-tint', tintOf(meal));
        mode = 'none';
        if (meal?.parts?.length && window.OzmanMeal && stage3d) {
            view = window.OzmanMeal.mount(stage3d, { shape: meal.shape, parts: meal.parts, locked: true, assemble: true, height: stage3d.clientHeight || 420 });
            if (stage3d.querySelector('canvas')) {
                mode = '3d';
                // Named in the order they land: the bottom of a burger first.
                items = view.order().map((name) => { const li = document.createElement('li'); li.textContent = name; partsList.append(li); return li; });
            } else { view.destroy(); view = null; }
        }
        if (mode === 'none' && image && photo) { photo.src = image; mode = 'photo'; }
        if (photo) photo.hidden = mode !== 'photo';
        if (stage3d) stage3d.hidden = mode !== '3d';
        if (partsList) partsList.hidden = mode !== '3d';
        visual?.classList.toggle('is-empty', mode === 'none');
    };
    // A photo on a white studio background sits on the page like a cut-out; any other photo keeps its frame.
    photo?.addEventListener('load', () => {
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
            if (n > 8) visual?.style.setProperty('--nx-tint', `rgb(${Math.round(r / n)}, ${Math.round(gr / n)}, ${Math.round(b / n)})`);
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
    const show = (index) => {
        current = index;
        chapters.forEach((chapter, i) => chapter.classList.toggle('on', i === index));
        fit(chapters[index]);
        dots.forEach((dot, i) => { dot.classList.toggle('on', i === index); dot.setAttribute('aria-selected', String(i === index)); });
        mount(chapters[index]);
    };

    let queued = false;
    const frame = () => {
        queued = false;
        const way = travel();
        const progress = way > 0 ? clamp((window.scrollY - top()) / way) : 0;
        const at = Math.min(chapters.length - 1, Math.floor(progress * chapters.length));
        const t = clamp(progress * chapters.length - at);
        if (at !== current) show(at);
        // Each meal: comes in, is put together, stays whole for a moment, and leaves (the last one stays).
        const built = smooth((t - 0.06) / 0.62);
        const last = at === chapters.length - 1;
        const fade = Math.min(smooth(t / 0.07 + (at === 0 ? 1 : 0)), last ? 1 : 1 - smooth((t - 0.93) / 0.07));
        if (visual) { visual.style.opacity = String(fade); visual.style.setProperty('--nx-p', built.toFixed(3)); }
        if (mode === '3d' && view) {
            view.assemble(built);
            const n = items.length;
            items.forEach((li, i) => li.classList.toggle('in', built * (n + 0.5) - i > 0.55));
        }
        if (hint) hint.classList.toggle('off', progress > 0.015);
    };
    const queue = () => { if (!queued) { queued = true; requestAnimationFrame(frame); } };
    window.addEventListener('scroll', queue, { passive: true });
    window.addEventListener('resize', () => { if (current >= 0) fit(chapters[current]); queue(); });
    // The 3D drawing loads as a module after this file: once it is there, the current meal is drawn again in 3D.
    if (!window.OzmanMeal) window.addEventListener('ozmeal:ready', () => { current = -1; queue(); }, { once: true });
    frame();
})();
