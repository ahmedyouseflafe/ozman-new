// The meal in 3D, taken apart: each part is drawn from what the restaurant confirmed (no model files needed).
// Burgers and sandwiches are a stack; pizzas, plates, bowls, wraps and desserts are laid out. Tapping a part the
// kitchen can leave out takes it out (it slides away, the stack closes up); tapping again puts it back.
// The chips under it do the same, for keyboards and screen readers. window.OzmanMeal.mount(el, options).
import * as THREE from './vendor/three/three.module.min.js';

const COLORS = {
    bun_top: 0xd9903c, bun_bottom: 0xcf8a3d, bread: 0xe8c48a, wrap: 0xecd3a0, dough: 0xe2b070, patty: 0x5b3422, chicken: 0xc8893a,
    falafel: 0x7a5528, meat: 0x8a4b2e, fish: 0xe9c79a, cheese: 0xf6c23e, lettuce: 0x5fb33a, tomato: 0xe0413a, onion: 0xeedff3,
    pickle: 0x7d9a38, sauce: 0xf1e2b8, egg: 0xfbfaf4, bacon: 0xb5533c, mushroom: 0xc9a77c, pepper: 0x3f9a3a, olive: 0x2b2b2b,
    corn: 0xf3cf3a, fries: 0xf2c04b, rice: 0xf5f1e6, salad: 0x6fbf47, potato: 0xe6c27a, cream: 0xfff6e8, fruit: 0xe94b6a,
    nuts: 0xa8743f, other: 0xd8c3a0,
};
// How tall each part is in a stack (the bun is 1 wide).
const HEIGHT = { bun_top: 0.55, bun_bottom: 0.3, bread: 0.2, wrap: 0.08, dough: 0.14, patty: 0.28, chicken: 0.26, falafel: 0.3, meat: 0.22, fish: 0.2,
    cheese: 0.05, lettuce: 0.1, tomato: 0.09, onion: 0.06, pickle: 0.05, sauce: 0.04, egg: 0.12, bacon: 0.07, mushroom: 0.1, pepper: 0.06,
    olive: 0.06, corn: 0.06, fries: 0.16, rice: 0.1, salad: 0.1, potato: 0.12, cream: 0.1, fruit: 0.12, nuts: 0.06, other: 0.12 };
const MAIN = ['patty', 'chicken', 'falafel', 'meat', 'fish'];
const STACKS = ['burger', 'sandwich'];

const sauceColor = (name) => {
    const n = String(name).toLowerCase();
    if (/كاتش|ketchup|كتشب|بندورة/.test(n)) return 0xc8281e;
    if (/خردل|mustard/.test(n)) return 0xe3b51c;
    if (/باربك|bbq|باربي/.test(n)) return 0x6b2d18;
    if (/حار|هريس|spicy|chili|سريراتشا/.test(n)) return 0xe0561e;
    if (/طحين|tahini/.test(n)) return 0xd9c19a;
    if (/ثوم|toum|garlic|مايو|mayo/.test(n)) return 0xfbf3df;
    if (/جبن|cheese/.test(n)) return 0xf4b93a;
    return COLORS.sauce;
};

// A small fixed random, so the same meal always looks the same.
const rnd = (seed) => () => ((seed = (seed * 16807) % 2147483647) - 1) / 2147483646;

function material(color, extra = {}) {
    return new THREE.MeshStandardMaterial({ color, roughness: 0.62, metalness: 0.02, transparent: true, ...extra });
}

function wavyDisc(radius, waves, amp, thick, color, ruffle = 0) {
    const geo = new THREE.CylinderGeometry(radius, radius, thick, 96, 1);
    const p = geo.attributes.position;
    for (let i = 0; i < p.count; i++) {
        const x = p.getX(i), z = p.getZ(i), r = Math.hypot(x, z);
        if (r < 0.01) continue;
        const a = Math.atan2(z, x), k = 1 + Math.sin(a * waves) * amp;
        p.setX(i, x * k); p.setZ(i, z * k);
        if (ruffle) p.setY(i, p.getY(i) + Math.sin(a * waves * 1.7) * ruffle * (r / radius));
    }
    geo.computeVertexNormals();
    return new THREE.Mesh(geo, material(color, { side: THREE.DoubleSide }));
}

function scatter(group, count, radius, make, seed) {
    const r = rnd(seed);
    for (let i = 0; i < count; i++) {
        const m = make(r);
        const a = r() * Math.PI * 2, d = Math.sqrt(r()) * radius;
        m.position.x += Math.cos(a) * d; m.position.z += Math.sin(a) * d;
        m.rotation.y = r() * Math.PI * 2;
        group.add(m);
    }
}

// One part of a stack, from its bottom (y = 0) up.
function stackPiece(part, shape, i) {
    const g = new THREE.Group(), c = part.layer === 'sauce' ? sauceColor(part.name) : (COLORS[part.layer] ?? COLORS.other), h = HEIGHT[part.layer] ?? 0.12;
    const square = shape === 'sandwich';
    switch (part.layer) {
        case 'bun_top': {
            const dome = new THREE.Mesh(new THREE.SphereGeometry(1.02, 40, 20, 0, Math.PI * 2, 0, Math.PI / 2), material(c));
            dome.scale.y = 0.54; g.add(dome);
            scatter(g, 34, 0.78, (r) => { const s = new THREE.Mesh(new THREE.SphereGeometry(0.035, 6, 4), material(0xfbf1d6)); s.scale.set(1, 0.5, 1.8); return s; }, 7 + i);
            g.children.slice(1).forEach((s) => { const d = Math.hypot(s.position.x, s.position.z); s.position.y = 0.54 * Math.sqrt(Math.max(0, 1 - (d / 1.02) ** 2)) + 0.005; });
            break;
        }
        case 'bun_bottom': case 'bread': case 'wrap': case 'dough': {
            const m = square ? new THREE.Mesh(new THREE.BoxGeometry(2.05, h, 2.05), material(c)) : new THREE.Mesh(new THREE.CylinderGeometry(1, 0.96, h, 48), material(c));
            m.position.y = h / 2; g.add(m);
            if (square) { const crust = new THREE.Mesh(new THREE.BoxGeometry(2.12, h * 0.96, 2.12), material(0xb9772f)); crust.position.y = h / 2; crust.scale.set(1, 0.98, 1); g.add(crust); m.scale.set(0.97, 1.02, 0.97); }
            break;
        }
        case 'cheese': {
            const geo = new THREE.BoxGeometry(2.0, h, 2.0, 14, 1, 14), p = geo.attributes.position;
            for (let k = 0; k < p.count; k++) { const d = Math.hypot(p.getX(k), p.getZ(k)); if (d > 0.95) p.setY(k, p.getY(k) - (d - 0.95) * 0.42); }
            geo.computeVertexNormals();
            const m = new THREE.Mesh(geo, material(c, { roughness: 0.4 })); m.rotation.y = Math.PI / 4; m.position.y = h / 2 + 0.02; g.add(m);
            break;
        }
        case 'lettuce': case 'salad': { const m = wavyDisc(1.14, 11, 0.06, h * 0.6, c, 0.05); m.position.y = h / 2; g.add(m); break; }
        case 'sauce': { const m = wavyDisc(1.0, 7, 0.07, h, c); m.material.roughness = 0.25; m.position.y = h / 2; g.add(m); break; }
        case 'tomato': [[0.45, 0.2], [-0.42, 0.3], [0, -0.48]].forEach(([x, z]) => {
            const m = new THREE.Mesh(new THREE.CylinderGeometry(0.46, 0.46, h, 28), material(c)); m.position.set(x, h / 2, z); g.add(m);
            const core = new THREE.Mesh(new THREE.CylinderGeometry(0.3, 0.3, h + 0.004, 20), material(0xf07a5c)); core.position.set(x, h / 2, z); g.add(core);
        }); break;
        case 'onion': case 'pepper': [[0.4, 0.25, 0.5], [-0.38, 0.3, 0.42], [0.05, -0.45, 0.46]].forEach(([x, z, rr]) => {
            const m = new THREE.Mesh(new THREE.TorusGeometry(rr, 0.045, 8, 32), material(c)); m.rotation.x = Math.PI / 2; m.position.set(x, h / 2, z); g.add(m);
        }); break;
        case 'pickle': case 'olive': scatter(g, 5, 0.62, () => { const m = new THREE.Mesh(new THREE.CylinderGeometry(0.26, 0.26, h, 20), material(c)); m.position.y = h / 2; return m; }, 3 + i); break;
        case 'bacon': [-0.35, 0.35].forEach((z) => {
            const geo = new THREE.BoxGeometry(2.0, h * 0.6, 0.34, 30, 1, 1), p = geo.attributes.position;
            for (let k = 0; k < p.count; k++) p.setY(k, p.getY(k) + Math.sin(p.getX(k) * 6) * 0.035);
            geo.computeVertexNormals(); const m = new THREE.Mesh(geo, material(c)); m.position.set(0, h / 2, z); g.add(m);
        }); break;
        case 'egg': {
            const white = wavyDisc(0.95, 6, 0.08, h * 0.5, c); white.position.y = h * 0.25; g.add(white);
            const yolk = new THREE.Mesh(new THREE.SphereGeometry(0.36, 24, 12, 0, Math.PI * 2, 0, Math.PI / 2), material(0xf6a91b, { roughness: 0.3 })); yolk.scale.y = 0.6; yolk.position.y = h * 0.5; g.add(yolk);
            break;
        }
        case 'falafel': scatter(g, 4, 0.5, () => { const m = new THREE.Mesh(new THREE.SphereGeometry(0.36, 18, 12), material(c, { roughness: 0.9 })); m.scale.y = 0.7; m.position.y = h / 2; return m; }, 11); break;
        case 'mushroom': case 'corn': case 'nuts': case 'fruit':
            scatter(g, 9, 0.75, () => { const m = new THREE.Mesh(new THREE.SphereGeometry(0.16, 12, 8), material(c)); m.scale.y = 0.6; m.position.y = h / 2; return m; }, 5 + i); break;
        default: {
            // Patty, chicken, meat, fish and anything else: a thick round, a little bumpy at the edge.
            const geo = new THREE.CylinderGeometry(1.04, 1.04, h, 48, 2), p = geo.attributes.position, r = rnd(19 + i);
            for (let k = 0; k < p.count; k++) { const x = p.getX(k), z = p.getZ(k); if (Math.hypot(x, z) > 0.9) { const f = 1 + (r() - 0.5) * 0.06; p.setX(k, x * f); p.setZ(k, z * f); } }
            geo.computeVertexNormals();
            const m = new THREE.Mesh(geo, material(c, { roughness: 0.85 })); m.position.y = h / 2;
            if (square) m.scale.set(0.95, 1, 0.95);
            g.add(m);
        }
    }
    return { group: g, height: h };
}

// A part laid on a plate, a pizza, in a bowl or a wrap: a small heap or scattered pieces around (x, z).
function heap(part, i, radius = 0.42) {
    const g = new THREE.Group(), c = part.layer === 'sauce' ? sauceColor(part.name) : (COLORS[part.layer] ?? COLORS.other);
    if (part.layer === 'fries') {
        const r = rnd(31 + i);
        for (let k = 0; k < 14; k++) { const m = new THREE.Mesh(new THREE.BoxGeometry(0.08, 0.08, 0.6), material(c)); m.position.set((r() - 0.5) * radius * 1.4, 0.05 + r() * 0.16, (r() - 0.5) * radius); m.rotation.set(r() * 0.4, r() * Math.PI, r() * 0.3); g.add(m); }
    } else if (part.layer === 'sauce') {
        const cup = new THREE.Mesh(new THREE.CylinderGeometry(0.24, 0.19, 0.16, 24), material(0xffffff)); cup.position.y = 0.08; g.add(cup);
        const s = new THREE.Mesh(new THREE.CylinderGeometry(0.21, 0.21, 0.02, 24), material(c, { roughness: 0.25 })); s.position.y = 0.16; g.add(s);
    } else if (['onion', 'pepper', 'olive', 'pickle', 'tomato', 'corn', 'mushroom', 'nuts', 'fruit'].includes(part.layer)) {
        scatter(g, 7, radius * 0.8, () => {
            const m = part.layer === 'onion' || part.layer === 'pepper' || part.layer === 'olive'
                ? new THREE.Mesh(new THREE.TorusGeometry(0.1, 0.03, 6, 16), material(c)) : new THREE.Mesh(new THREE.SphereGeometry(0.1, 10, 8), material(c));
            if (m.geometry.type === 'TorusGeometry') m.rotation.x = Math.PI / 2;
            m.position.y = 0.08; return m;
        }, 13 + i);
    } else {
        const m = new THREE.Mesh(new THREE.SphereGeometry(radius, 28, 16), material(c, { roughness: MAIN.includes(part.layer) ? 0.85 : 0.6 }));
        m.scale.y = MAIN.includes(part.layer) ? 0.42 : 0.5; m.position.y = radius * 0.2; g.add(m);
        if (part.layer === 'salad') scatter(g, 5, radius * 0.6, () => { const t = new THREE.Mesh(new THREE.SphereGeometry(0.07, 8, 6), material(0xe0413a)); t.position.y = radius * 0.42; return t; }, 41 + i);
    }
    return g;
}

function build(meal) {
    const root = new THREE.Group(), pieces = [];
    const parts = meal.parts || [];
    if (STACKS.includes(meal.shape)) {
        // Listed top to bottom; built from the bottom up.
        [...parts].reverse().forEach((part, i) => { const { group, height } = stackPiece(part, meal.shape, i); root.add(group); pieces.push({ part, group, height }); });
    } else if (meal.shape === 'pizza') {
        const dough = parts.find((p) => p.layer === 'dough');
        const base = new THREE.Group();
        const crust = new THREE.Mesh(new THREE.CylinderGeometry(1.55, 1.5, 0.12, 64), material(COLORS.dough)); crust.position.y = 0.06; base.add(crust);
        const rim = new THREE.Mesh(new THREE.TorusGeometry(1.5, 0.1, 12, 64), material(0xd4974e)); rim.rotation.x = Math.PI / 2; rim.position.y = 0.13; base.add(rim);
        root.add(base); pieces.push({ part: dough || { name: '', layer: 'dough', removable: false }, group: base, fixed: true, hidden: !dough });
        parts.filter((p) => p !== dough).forEach((part, i) => {
            const g = new THREE.Group();
            if (part.layer === 'sauce' || part.layer === 'cheese') {
                const m = wavyDisc(part.layer === 'sauce' ? 1.42 : 1.36, 9, 0.025, 0.03, part.layer === 'sauce' ? sauceColor(part.name || 'كاتشب') : 0xf7d774, 0);
                m.position.y = part.layer === 'sauce' ? 0.135 : 0.16; g.add(m);
            } else {
                scatter(g, 10, 1.15, () => { const one = heap({ ...part }, i, 0.12); one.scale.setScalar(0.9); one.position.y = 0.12; return one; }, 23 + i * 7);
            }
            root.add(g); pieces.push({ part, group: g });
        });
    } else if (meal.shape === 'wrap') {
        // A rolled wrap lying down, closed at one end; what is inside spills out of the open end.
        const wrap = parts.find((p) => p.layer === 'wrap' || p.layer === 'bread');
        const rg = new THREE.Group();
        const roll = new THREE.Mesh(new THREE.CylinderGeometry(0.62, 0.5, 2.2, 40, 1, true), material(COLORS.wrap, { side: THREE.DoubleSide }));
        roll.rotation.z = Math.PI / 2; rg.add(roll);
        const cap = new THREE.Mesh(new THREE.SphereGeometry(0.5, 28, 14, 0, Math.PI * 2, 0, Math.PI / 2), material(COLORS.wrap)); cap.rotation.z = Math.PI / 2; cap.position.x = -1.1; cap.scale.y = 0.55; rg.add(cap);
        const fold = new THREE.Mesh(new THREE.TorusGeometry(0.6, 0.05, 8, 40), material(0xd9b97e)); fold.rotation.y = Math.PI / 2; fold.position.x = 1.1; rg.add(fold);
        const body = new THREE.Group(); body.rotation.z = 0.32; body.position.set(-0.25, 0.1, 0); root.add(body);
        rg.position.set(-0.3, 0.62, 0); body.add(rg);
        pieces.push({ part: wrap || { name: '', layer: 'wrap', removable: false }, group: rg, fixed: true, hidden: !wrap });
        parts.filter((p) => p !== wrap).forEach((part, i) => {
            const g = new THREE.Group(), r = rnd(57 + i * 11), c = part.layer === 'sauce' ? sauceColor(part.name) : (COLORS[part.layer] ?? COLORS.other);
            for (let k = 0; k < 6; k++) {
                const m = part.layer === 'fries' ? new THREE.Mesh(new THREE.BoxGeometry(0.42, 0.08, 0.08), material(c))
                    : new THREE.Mesh(new THREE.SphereGeometry(part.layer === 'sauce' ? 0.1 : 0.15, 12, 8), material(c, { roughness: part.layer === 'sauce' ? 0.25 : 0.75 }));
                const a = r() * Math.PI * 2;
                const d2 = 0.1 + r() * 0.34;
                m.position.set(0.85 + r() * 0.5, 0.62 + Math.sin(a) * d2, Math.cos(a) * d2);
                m.rotation.set(r(), r() * 3, r());
                if (MAIN.includes(part.layer)) m.scale.set(1.5, 0.7, 1.1);
                g.add(m);
            }
            body.add(g); pieces.push({ part, group: g });
        });
    } else {
        // Plate, bowl or dessert: the main part in the middle, the rest around it.
        const bowl = meal.shape === 'bowl';
        const dish = bowl
            ? new THREE.Mesh(new THREE.LatheGeometry([0, 0.5, 1.0, 1.3, 1.45].map((x, k) => new THREE.Vector2(x, [0, 0.02, 0.2, 0.5, 0.75][k])), 48), material(0xffffff, { side: THREE.DoubleSide, roughness: 0.3 }))
            : new THREE.Mesh(new THREE.CylinderGeometry(1.9, 1.55, 0.08, 64), material(0xffffff, { roughness: 0.3 }));
        dish.position.y = bowl ? 0 : 0.04; root.add(dish);
        const main = parts.findIndex((p) => MAIN.includes(p.layer));
        const ring = parts.filter((_, k) => k !== main);
        parts.forEach((part, i) => {
            const g = heap(part, i, bowl ? 0.38 : 0.45);
            if (i === main) g.position.set(0, bowl ? 0.25 : 0.08, 0);
            else { const k = ring.indexOf(part), a = (k / Math.max(1, ring.length)) * Math.PI * 2 + 0.4, d = main >= 0 ? (bowl ? 0.72 : 1.05) : (ring.length > 1 ? 0.7 : 0); g.position.set(Math.cos(a) * d, bowl ? 0.3 : 0.08, Math.sin(a) * d); }
            root.add(g); pieces.push({ part, group: g });
        });
    }
    return { root, pieces, stack: STACKS.includes(meal.shape) };
}

const CSS = `
.ozm{display:grid;gap:10px}
.ozm-stage{position:relative;height:var(--ozm-h,230px);border-radius:18px;background:radial-gradient(circle at 50% 70%,rgba(255,214,150,.22),transparent 60%);touch-action:pan-y;cursor:grab;overflow:hidden}
.ozm-stage canvas{display:block;width:100%;height:100%}
.ozm-tip{position:absolute;inset-inline:0;bottom:8px;margin:auto;width:max-content;max-width:90%;padding:5px 12px;border-radius:999px;background:rgba(20,14,40,.78);color:#fff;font:700 12px/1.4 inherit;opacity:0;transition:opacity .25s;pointer-events:none}
.ozm-tip.on{opacity:1}
.ozm-chips{display:flex;flex-wrap:wrap;gap:6px}
.ozm-chip{display:inline-flex;align-items:center;gap:6px;border:1px solid rgba(124,92,255,.3);background:rgba(124,92,255,.08);color:inherit;border-radius:999px;padding:5px 11px;font:700 13px/1.3 inherit;cursor:pointer;transition:background .2s,opacity .2s}
.ozm-chip i{width:10px;height:10px;border-radius:50%;flex:none;box-shadow:inset 0 0 0 1px rgba(0,0,0,.15)}
.ozm-chip[aria-pressed=true]{opacity:.62;background:transparent;border-style:dashed;text-decoration:line-through}
.ozm-chip[aria-disabled=true]{cursor:default;opacity:.8;border-color:transparent;background:rgba(127,127,127,.1)}
.ozm-chip:focus-visible{outline:2px solid #7c5cff;outline-offset:2px}
@media (prefers-reduced-motion:reduce){.ozm-tip{transition:none}}
`;

function webgl() {
    try { const c = document.createElement('canvas'); return !!(c.getContext('webgl2') || c.getContext('webgl')); } catch (e) { return false; }
}

function mount(el, options) {
    const meal = { shape: options.shape || 'plate', parts: options.parts || [] };
    const labels = { without: 'بدون', back: 'رجّعت', core: 'هاد أساسي بالوجبة', hint: 'اكبس على أي مكوّن لتشيله', ...(options.labels || {}) };
    const removed = new Set(options.removed || []);
    if (!document.getElementById('ozm-css')) { const s = document.createElement('style'); s.id = 'ozm-css'; s.textContent = CSS; document.head.append(s); }
    el.classList.add('ozm'); el.innerHTML = '';
    if (options.height) el.style.setProperty('--ozm-h', options.height + 'px');
    const stage = document.createElement('div'); stage.className = 'ozm-stage';
    const tip = document.createElement('div'); tip.className = 'ozm-tip'; tip.setAttribute('aria-live', 'polite');
    const chips = document.createElement('div'); chips.className = 'ozm-chips'; chips.setAttribute('role', 'group');
    if (options.chipsLabel) chips.setAttribute('aria-label', options.chipsLabel);
    const can3d = options.noCanvas !== true && webgl();
    // A showcase (options.locked) only shows the meal: nothing can be taken out there, so no chips and no hint.
    const locked = options.locked === true;
    // options.assemble: the meal starts apart and is put together as assemble(0..1) is fed (a page ties it to its scroll).
    let assembled = options.assemble === true ? 0 : null;
    if (can3d) { stage.append(tip); el.append(stage); }
    if (!locked) el.append(chips);
    let tipTimer;
    const say = (text) => { tip.textContent = text; tip.classList.add('on'); clearTimeout(tipTimer); tipTimer = setTimeout(() => tip.classList.remove('on'), 1800); };

    const hex = (layer, name) => '#' + (layer === 'sauce' ? sauceColor(name) : (COLORS[layer] ?? COLORS.other)).toString(16).padStart(6, '0');
    const drawChips = () => {
        chips.innerHTML = '';
        meal.parts.forEach((part) => {
            const b = document.createElement('button'); b.type = 'button'; b.className = 'ozm-chip';
            const out = removed.has(part.name);
            b.innerHTML = `<i style="background:${hex(part.layer, part.name)}"></i><span></span>`;
            b.querySelector('span').textContent = out ? `${labels.without} ${part.name}` : part.name;
            if (part.removable) b.setAttribute('aria-pressed', String(out)); else { b.setAttribute('aria-disabled', 'true'); b.title = labels.core; }
            b.onclick = () => toggle(part);
            chips.append(b);
        });
    };
    const toggle = (part) => {
        if (!part.removable) { say(`${part.name}: ${labels.core}`); shake(part); return; }
        if (removed.has(part.name)) { removed.delete(part.name); say(`${labels.back} ${part.name} ✓`); } else { removed.add(part.name); say(`${labels.without} ${part.name}`); }
        drawChips(); layout();
        options.onChange?.([...removed]);
    };

    let cleanup = null, renderer, scene, camera, built, frame, visible = true, spin = 0, dragging = null, lastInteract = 0, shakeT = new Map();
    // A showcase keeps the meal alive: it bobs, leans towards the pointer (tilt) and turns with the page's scroll (turn).
    let lean = [0, 0];
    const back = (v) => 1 + 1.5 * Math.pow(v - 1, 3) + 0.5 * Math.pow(v - 1, 2);
    const shake = (part) => { const p = built?.pieces.find((x) => x.part === part); if (p) shakeT.set(p, performance.now()); };
    const layout = () => {
        if (!built) return;
        let y = 0;
        built.pieces.forEach((p) => {
            const out = removed.has(p.part.name) && p.part.removable;
            p.target = { out, y: built.stack ? y : p.group.position.y };
            if (built.stack && !out) y += p.height;
        });
        built.height = y;
    };
    if (can3d) {
        renderer = new THREE.WebGLRenderer({ antialias: true, alpha: true, powerPreference: 'low-power' });
        renderer.setPixelRatio(Math.min(2, window.devicePixelRatio || 1));
        renderer.outputColorSpace = THREE.SRGBColorSpace;
        stage.prepend(renderer.domElement);
        scene = new THREE.Scene();
        scene.add(new THREE.HemisphereLight(0xfff6e8, 0x6b5a4a, 1.25));
        const sun = new THREE.DirectionalLight(0xffffff, 1.6); sun.position.set(2.5, 4, 3); scene.add(sun);
        const rim = new THREE.DirectionalLight(0xffd9a8, 0.6); rim.position.set(-3, 2, -2); scene.add(rim);
        camera = new THREE.PerspectiveCamera(32, 1, 0.1, 50);
        built = build(meal); scene.add(built.root);
        built.pieces.forEach((p) => { if (p.hidden) p.group.visible = false; p.home = p.group.position.clone(); p.k = 0; });
        layout();
        built.pieces.forEach((p) => { if (built.stack) p.group.position.y = p.target.y; });
        const fit = () => {
            const w = stage.clientWidth || 300, h = stage.clientHeight || 230;
            renderer.setSize(w, h, false); camera.aspect = w / h; camera.updateProjectionMatrix();
        };
        fit();
        const ro = new ResizeObserver(fit); ro.observe(stage);
        const io = new IntersectionObserver(([e]) => { visible = e.isIntersecting; }); io.observe(stage);
        const ray = new THREE.Raycaster(), ptr = new THREE.Vector2();
        const pick = (ev) => {
            const r = renderer.domElement.getBoundingClientRect();
            ptr.set(((ev.clientX - r.left) / r.width) * 2 - 1, -((ev.clientY - r.top) / r.height) * 2 + 1);
            ray.setFromCamera(ptr, camera);
            const hits = ray.intersectObjects(built.pieces.filter((p) => p.group.visible && !p.target.out).map((p) => p.group), true);
            if (!hits.length) return null;
            let o = hits[0].object; while (o && !built.pieces.some((p) => p.group === o)) o = o.parent;
            return built.pieces.find((p) => p.group === o) || null;
        };
        stage.addEventListener('pointerdown', (e) => { dragging = { x: e.clientX, y: e.clientY, spin, moved: false }; lastInteract = performance.now(); });
        stage.addEventListener('pointermove', (e) => {
            if (!dragging) return;
            const dx = e.clientX - dragging.x; if (Math.abs(dx) > 6) dragging.moved = true;
            spin = dragging.spin + dx * 0.012; lastInteract = performance.now();
        });
        const up = (e) => {
            if (dragging && !dragging.moved && !locked) { const p = pick(e); if (p && !p.fixed) toggle(p.part); else if (p?.fixed) say(labels.core); }
            dragging = null; lastInteract = performance.now();
        };
        stage.addEventListener('pointerup', up);
        stage.addEventListener('pointerleave', () => { dragging = null; });
        const still = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
        let prev = performance.now();
        const tick = (now) => {
            frame = requestAnimationFrame(tick);
            const dt = Math.min(0.05, (now - prev) / 1000); prev = now;
            if (!visible) return;
            if (!dragging && !still && now - lastInteract > 1600) spin += dt * (locked ? 0.22 : 0.45);
            built.root.rotation.y = spin;
            if (locked) {
                built.root.position.y = still ? 0 : Math.sin(now / 1100) * 0.03;
                built.root.rotation.x += (lean[0] - built.root.rotation.x) * Math.min(1, dt * 5);
                built.root.rotation.z += (lean[1] - built.root.rotation.z) * Math.min(1, dt * 5);
            }
            const count = built.pieces.length;
            built.pieces.forEach((p, i) => {
                const goal = p.target?.out ? 1 : 0;
                p.k += (goal - p.k) * Math.min(1, dt * 7);
                // Being put together: each part has its own stretch of the way, drops in from above and settles.
                const q = assembled == null ? 1 : Math.max(0, Math.min(1, assembled * (count + 0.5) - i));
                // It lands a touch too deep and springs back (and is stretched on the way down, pressed as it lands).
                const landed = back(q);
                const drop = (1 - landed) * 2.4;
                if (assembled != null) p.group.scale.y = 1 + (1 - landed) * 0.15;
                if (built.stack) {
                    if (assembled == null) p.group.position.y += (p.target.y - p.group.position.y) * Math.min(1, dt * 8);
                    else p.group.position.y = p.target.y + drop;
                }
                const side = p.k * 2.6;
                p.group.position.x = p.home.x + side; p.group.position.z = p.home.z;
                if (!built.stack) p.group.position.y = p.home.y + p.k * 0.8 + drop;
                if (assembled != null) p.group.rotation.z = (i % 2 ? 1 : -1) * 0.1 * (drop / 2.4);
                const fade = (1 - p.k) * Math.min(1, q * 3);
                p.group.traverse((o) => { if (o.material) o.material.opacity = Math.max(0, fade); });
                p.group.visible = !p.hidden && fade > 0.02;
                const st = shakeT.get(p);
                if (st) { const t = (now - st) / 1000; p.group.rotation.z = t < 0.5 ? Math.sin(t * 40) * 0.05 * (1 - t * 2) : 0; if (t >= 0.5) shakeT.delete(p); }
            });
            const h = built.stack ? Math.max(0.6, built.height) : 0.6;
            const flat = !built.stack;
            const look = meal.shape === 'wrap' ? 0.55 : (flat ? 0.1 : h * 0.45);
            if (meal.shape === 'wrap') camera.position.set(0, 2.1, 5.4);
            else camera.position.set(0, flat ? 3.4 : h * 0.55 + 1.6, flat ? 3.9 : 4.6 + h * 0.6);
            // A tall, narrow stage (a showcase on a phone) sees less to the sides: step back so the whole meal stays in view.
            const pull = Math.max(1, (flat ? 1.5 : 1.05) / camera.aspect);
            if (pull > 1) { camera.position.y = look + (camera.position.y - look) * pull; camera.position.z *= pull; }
            camera.lookAt(0, look, 0);
            renderer.render(scene, camera);
        };
        frame = requestAnimationFrame(tick);
        if (!locked) setTimeout(() => say(labels.hint), 600);
        cleanup = () => { cancelAnimationFrame(frame); ro.disconnect(); io.disconnect(); renderer.dispose(); renderer.domElement.remove(); };
    }
    drawChips();
    const api = {
        removed: () => [...removed],
        setRemoved(names) { removed.clear(); (names || []).forEach((n) => removed.add(n)); drawChips(); layout(); },
        /** How far the meal is put together, 0 (apart) to 1 (whole); null goes back to the usual, whole meal. */
        assemble(value) { assembled = value == null ? null : Math.max(0, Math.min(1, Number(value) || 0)); },
        /** Turns the meal by this much more (radians): a page feeds it its scroll, so the meal turns as the page moves. */
        turn(by) { spin += Number(by) || 0; },
        /** Leans the meal a little (radians, forwards and sideways): a page feeds it where the pointer is. */
        tilt(forwards, sideways) { lean = [Number(forwards) || 0, Number(sideways) || 0]; },
        /** The parts in the order they land, for a page that names each one as it arrives. */
        order: () => (built ? built.pieces.filter((p) => !p.hidden).map((p) => p.part.name) : meal.parts.map((p) => p.name)),
        destroy() { cleanup?.(); el.innerHTML = ''; },
    };
    return api;
}

// ── Small 3D pictures for cards and baskets ────────────────────────────────────────────────────────────────────
// One hidden WebGL renderer draws every small 3D picture on the page into its own 2D canvas (browsers allow only a
// few WebGL canvases), only while it is on screen. A meal is drawn from its parts (without the ones taken out),
// clothes hang on a hanger that sways, anything else turns gently as a card; products with a real 3D model use
// model-viewer, which shares one renderer of its own.
const hub = { renderer: null, items: new Set(), frame: 0, size: [0, 0], io: null };
const reduced = () => window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
const texCache = new Map();

function texture(url) {
    if (!texCache.has(url)) {
        texCache.set(url, new Promise((resolve) => {
            const img = new Image();
            if (new URL(url, location.href).origin !== location.origin) img.crossOrigin = 'anonymous';
            img.onload = () => { const t = new THREE.Texture(img); t.colorSpace = THREE.SRGBColorSpace; t.anisotropy = 4; t.needsUpdate = true; resolve({ t, ratio: img.naturalWidth / Math.max(1, img.naturalHeight) }); };
            img.onerror = () => resolve(null);
            img.src = url;
        }));
    }
    return texCache.get(url);
}

function roundedPlane(w, h, r) {
    const s = new THREE.Shape(), x = -w / 2, y = -h / 2;
    s.moveTo(x + r, y); s.lineTo(x + w - r, y); s.quadraticCurveTo(x + w, y, x + w, y + r); s.lineTo(x + w, y + h - r);
    s.quadraticCurveTo(x + w, y + h, x + w - r, y + h); s.lineTo(x + r, y + h); s.quadraticCurveTo(x, y + h, x, y + h - r);
    s.lineTo(x, y + r); s.quadraticCurveTo(x, y, x + r, y);
    const g = new THREE.ShapeGeometry(s, 12), pos = g.attributes.position, uv = g.attributes.uv;
    for (let i = 0; i < pos.count; i++) uv.setXY(i, (pos.getX(i) - x) / w, (pos.getY(i) - y) / h);
    return g;
}

function lights(scene) {
    scene.add(new THREE.HemisphereLight(0xfff6e8, 0x6b5a4a, 1.25));
    const sun = new THREE.DirectionalLight(0xffffff, 1.5); sun.position.set(2.5, 4, 3); scene.add(sun);
    const rim = new THREE.DirectionalLight(0xffd9a8, 0.55); rim.position.set(-3, 2, -2); scene.add(rim);
}

async function photoScene(spec) {
    const scene = new THREE.Scene(); lights(scene);
    const root = new THREE.Group(); scene.add(root);
    const camera = new THREE.PerspectiveCamera(30, 1, 0.1, 50);
    const loaded = spec.image ? await texture(spec.image) : null;
    if (!loaded) return null;
    const ratio = Math.min(1.4, Math.max(0.55, loaded.ratio));
    const h = 2, w = h * ratio;
    const front = new THREE.Mesh(roundedPlane(w, h, 0.12), new THREE.MeshStandardMaterial({ map: loaded.t, roughness: 0.55, metalness: 0 }));
    const back = new THREE.Mesh(roundedPlane(w, h, 0.12), new THREE.MeshStandardMaterial({ color: 0xf4efe9, roughness: 0.8 }));
    back.rotation.y = Math.PI; back.position.z = -0.012;
    const card = new THREE.Group(); card.add(front, back); root.add(card);
    if (spec.kind === 'hanger') {
        // The garment hangs from a wooden hanger with a metal hook, a little below it.
        const wood = new THREE.MeshStandardMaterial({ color: 0x9a6a3c, roughness: 0.5 }), metal = new THREE.MeshStandardMaterial({ color: 0xc9cdd2, roughness: 0.25, metalness: 0.9 });
        const top = h / 2 + 0.05, half = Math.min(w / 2 + 0.05, 1.05);
        const curve = new THREE.CatmullRomCurve3([new THREE.Vector3(-half, top - 0.05, 0), new THREE.Vector3(-half * 0.5, top + 0.12, 0), new THREE.Vector3(0, top + 0.3, 0), new THREE.Vector3(half * 0.5, top + 0.12, 0), new THREE.Vector3(half, top - 0.05, 0)]);
        root.add(new THREE.Mesh(new THREE.TubeGeometry(curve, 40, 0.045, 10, false), wood));
        const hook = new THREE.Mesh(new THREE.TorusGeometry(0.13, 0.018, 8, 24, Math.PI * 1.4), metal); hook.position.set(0, top + 0.5, 0); hook.rotation.z = -0.5; root.add(hook);
        const stem = new THREE.Mesh(new THREE.CylinderGeometry(0.018, 0.018, 0.14, 8), metal); stem.position.set(0, top + 0.36, 0); root.add(stem);
        card.position.y = -0.02;
        camera.position.set(0, 0.25, 6.4); camera.lookAt(0, 0.25, 0);
    } else {
        camera.position.set(0, 0, 5.6); camera.lookAt(0, 0, 0);
    }
    return { scene, camera, update: (t) => {
        if (spec.kind === 'hanger') { root.rotation.y = Math.sin(t * 0.55) * 0.5; root.rotation.z = Math.sin(t * 0.9) * 0.025; }
        else { root.rotation.y = Math.sin(t * 0.5) * 0.32; root.rotation.x = Math.sin(t * 0.37) * 0.06; }
    } };
}

function mealScene(spec) {
    const removed = new Set(spec.removed || []);
    const meal = { shape: spec.shape, parts: (spec.parts || []).filter((p) => !(p.removable && removed.has(p.name))) };
    const scene = new THREE.Scene(); lights(scene);
    const built = build(meal); scene.add(built.root);
    let y = 0;
    built.pieces.forEach((p) => { if (p.hidden) p.group.visible = false; if (built.stack) { p.group.position.y = y; y += p.height; } });
    const camera = new THREE.PerspectiveCamera(32, 1, 0.1, 50);
    if (meal.shape === 'wrap') { camera.position.set(0, 2.1, 5.4); camera.lookAt(0, 0.55, 0); }
    else if (built.stack) { const h = Math.max(0.6, y); camera.position.set(0, h * 0.55 + 1.5, 4.3 + h * 0.6); camera.lookAt(0, h * 0.45, 0); }
    else { camera.position.set(0, 3.3, 3.8); camera.lookAt(0, 0.1, 0); }
    return { scene, camera, update: (t) => { built.root.rotation.y = t * 0.6; } };
}

function loop(now) {
    hub.frame = requestAnimationFrame(loop);
    const visible = [...hub.items].filter((i) => i.visible && i.ready);
    if (!visible.length) return;
    // Up to 8 pictures every frame; more take turns.
    const batch = visible.length <= 8 ? visible : visible.filter((_, k) => (k + Math.floor(now / 33)) % Math.ceil(visible.length / 8) === 0);
    const t = reduced() ? 0.6 : now / 1000;
    for (const item of batch) {
        const c = item.canvas, w = c.width, h = c.height;
        if (!w || !h) continue;
        if (hub.size[0] !== w || hub.size[1] !== h) { hub.renderer.setSize(w, h, false); hub.size = [w, h]; }
        item.view.camera.aspect = w / h; item.view.camera.updateProjectionMatrix();
        item.view.update(t + item.offset);
        hub.renderer.render(item.view.scene, item.view.camera);
        item.ctx.clearRect(0, 0, w, h);
        item.ctx.drawImage(hub.renderer.domElement, 0, 0, w, h);
        // The photo gives way only once its 3D picture is really there.
        if (!item.drawn) { item.drawn = true; item.el.classList.add('ozm-thumbed'); }
    }
}

function loadModelViewer() {
    if (customElements.get('model-viewer') || document.getElementById('ozMvJs')) return;
    document.head.append(Object.assign(document.createElement('script'), { id: 'ozMvJs', type: 'module', src: new URL('./vendor/model-viewer/model-viewer.min.js', import.meta.url).href }));
}

/**
 * thumb(el, spec): a small turning 3D picture inside el (sized by CSS). spec.kind: 'meal' ({shape, parts, removed}),
 * 'model' ({src, poster}), 'hanger' or 'card' ({image}). Keeps el's own content (a photo) if 3D can't be drawn.
 * Returns {destroy()}.
 */
function thumb(el, spec) {
    if (!el || !spec) return { destroy() {} };
    if (getComputedStyle(el).position === 'static') el.style.position = 'relative';
    if (spec.kind === 'model' && spec.src) {
        loadModelViewer();
        const mv = document.createElement('model-viewer');
        mv.setAttribute('src', spec.src); if (spec.poster) mv.setAttribute('poster', spec.poster);
        ['auto-rotate', 'disable-zoom', 'disable-pan'].forEach((a) => mv.setAttribute(a, ''));
        if (spec.interactive) mv.setAttribute('camera-controls', ''); else mv.style.pointerEvents = 'none';
        mv.setAttribute('rotation-per-second', '24deg'); mv.setAttribute('auto-rotate-delay', '0'); mv.setAttribute('interaction-prompt', 'none');
        mv.setAttribute('shadow-intensity', '0.6'); mv.setAttribute('exposure', '1.05'); mv.setAttribute('loading', 'lazy');
        mv.setAttribute('alt', spec.alt || '');
        mv.className = 'ozm-thumb';
        el.classList.add('ozm-thumbing', 'ozm-thumbed'); el.append(mv);
        return { destroy() { mv.remove(); el.classList.remove('ozm-thumbing', 'ozm-thumbed'); } };
    }
    if (!webgl()) return { destroy() {} };
    if (!hub.renderer) {
        hub.renderer = new THREE.WebGLRenderer({ antialias: true, alpha: true, preserveDrawingBuffer: true, powerPreference: 'low-power' });
        hub.renderer.outputColorSpace = THREE.SRGBColorSpace;
        hub.renderer.setClearColor(0x000000, 0);
        hub.io = new IntersectionObserver((entries) => entries.forEach((e) => { const it = [...hub.items].find((i) => i.canvas === e.target); if (it) it.visible = e.isIntersecting; }), { rootMargin: '80px' });
        hub.frame = requestAnimationFrame(loop);
    }
    const canvas = document.createElement('canvas'); canvas.className = 'ozm-thumb'; canvas.setAttribute('aria-hidden', 'true');
    const item = { el, canvas, ctx: canvas.getContext('2d'), visible: false, ready: false, drawn: false, offset: Math.random() * 6, view: null };
    const fit = () => { const r = el.getBoundingClientRect(), d = Math.min(2, window.devicePixelRatio || 1); canvas.width = Math.round(Math.min(640, r.width * d)); canvas.height = Math.round(Math.min(640, r.height * d)); };
    const ro = new ResizeObserver(fit); ro.observe(el);
    el.classList.add('ozm-thumbing'); el.append(canvas); fit();
    hub.items.add(item); hub.io.observe(canvas);
    Promise.resolve(spec.kind === 'meal' ? mealScene(spec) : photoScene(spec)).then((view) => {
        if (!view || !hub.items.has(item)) { canvas.remove(); el.classList.remove('ozm-thumbing'); return; }
        item.view = view; item.ready = true;
    });
    return { destroy() { hub.items.delete(item); hub.io.unobserve(canvas); ro.disconnect(); canvas.remove(); el.classList.remove('ozm-thumbing', 'ozm-thumbed'); } };
}

// What doesn't hang on a hanger: shoes, bags, watches, glasses and other accessories turn as a card.
const NOT_HUNG = /حذاء|احذي|أحذي|جزم|بوط|كوتش|سنيكر|صندل|شبشب|شوز|shoe|sneaker|boot|sandal|slipper|شنط|حقيب|bag|ساع|watch|نظار|glass|حزام|belt|قبع|طاقي|cap\b|hat\b|اكسسوار|إكسسوار|accessor|محفظ|wallet|عطر|perfume|سوار|خاتم|ring\b|necklace|قلاد/i;
export const hangs = (name) => !NOT_HUNG.test(String(name || ''));

/** Which picture fits a product: its 3D model, its meal parts, a hanger for clothes, a card for the rest. */
function specFor(product, extra = {}) {
    if (!product) return null;
    if (product.model_url) return { kind: 'model', src: product.model_url, poster: product.image, alt: product.name, ...extra };
    const meal = product.meal_parts || product.meal;
    if (meal?.parts?.length) return { kind: 'meal', shape: meal.shape, parts: meal.parts, ...extra };
    if (!product.image) return null;
    const clothes = product.shop_type === 'clothing' || product.shop?.type === 'clothing';
    return { kind: clothes && hangs(product.name) ? 'hanger' : 'card', image: product.image, ...extra };
}

const THUMB_CSS = `.ozm-thumb{position:absolute;inset:0;width:100%;height:100%;display:block;opacity:0;transition:opacity .5s}
.ozm-thumbed .ozm-thumb{opacity:1}.ozm-thumbed>img{opacity:0;transition:opacity .5s}model-viewer.ozm-thumb{--poster-color:transparent;background:transparent}`;
if (!document.getElementById('ozm-thumb-css')) document.head.append(Object.assign(document.createElement('style'), { id: 'ozm-thumb-css', textContent: THUMB_CSS }));

window.OzmanMeal = { mount, thumb, specFor, hangs };
window.Ozman3D = window.OzmanMeal;
window.dispatchEvent(new Event('ozmeal:ready'));
