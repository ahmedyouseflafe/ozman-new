// The shop as a room you walk into: a bright hall, one bay per section, the products framed on the walls with their
// prices, 3D models on pedestals. Drag to look around, tap the floor to walk, tap a product to step up to it.
// Fulla (the robot) can walk you to a product: the page answers her 'ozfulla:open' event.
import * as THREE from 'three';
import { GLTFLoader } from 'three/addons/loaders/GLTFLoader.js';

const data = JSON.parse(document.getElementById('roomData').textContent);
const T = JSON.parse(document.getElementById('roomText').textContent);
const sections = data.sections || [];
const $ = (id) => document.getElementById(id);
const rtl = document.documentElement.dir === 'rtl';
const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
const money = (n) => (n == null ? '' : `${Number(n).toLocaleString('en', { maximumFractionDigits: 2 })} ₪`);

if (!sections.length) { $('roomEmpty').hidden = false; $('roomLoading').hidden = true; }

// ── The hall ────────────────────────────────────────────────────────────────
const W = 7, H = 3.4, BAY = 9, EYE = 1.62, PER_WALL = 5, GAP = 1.6;
const length = Math.max(1, sections.length) * BAY;
const canvas = $('room');
const renderer = new THREE.WebGLRenderer({ canvas, antialias: true, powerPreference: 'high-performance' });
renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 2));
renderer.outputColorSpace = THREE.SRGBColorSpace;
renderer.toneMapping = THREE.ACESFilmicToneMapping;
renderer.toneMappingExposure = 1.05;
const scene = new THREE.Scene();
scene.background = new THREE.Color(0xeef2f5);
scene.fog = new THREE.Fog(0xeef2f5, 12, 34);
const camera = new THREE.PerspectiveCamera(62, 1, 0.05, 80);
camera.rotation.order = 'YXZ';

scene.add(new THREE.HemisphereLight(0xffffff, 0xd9dfe6, 1.35));
scene.add(new THREE.AmbientLight(0xffffff, 0.55));
const sun = new THREE.DirectionalLight(0xffffff, 0.9);
sun.position.set(2, 6, 4);
scene.add(sun);

const canvasTexture = (w, h, draw) => {
    const c = document.createElement('canvas');
    c.width = w; c.height = h;
    draw(c.getContext('2d'), w, h);
    const t = new THREE.CanvasTexture(c);
    t.colorSpace = THREE.SRGBColorSpace;
    t.anisotropy = 4;
    return t;
};

// Floor: warm pale tiles; walls: soft white; ceiling with light strips.
const floorTex = canvasTexture(256, 256, (g, w, h) => {
    g.fillStyle = '#e7e2da'; g.fillRect(0, 0, w, h);
    g.strokeStyle = 'rgba(120,110,100,.18)'; g.lineWidth = 3; g.strokeRect(0, 0, w, h);
});
floorTex.wrapS = floorTex.wrapT = THREE.RepeatWrapping;
floorTex.repeat.set(W / 1.2, (length + 12) / 1.2);
const floor = new THREE.Mesh(new THREE.PlaneGeometry(W, length + 12), new THREE.MeshStandardMaterial({ map: floorTex, roughness: 0.55, metalness: 0.05 }));
floor.rotation.x = -Math.PI / 2;
floor.position.set(0, 0, -length / 2 + 3);
floor.userData.floor = true;
scene.add(floor);

const wallMat = new THREE.MeshStandardMaterial({ color: 0xfbfbfc, roughness: 0.9, emissive: 0x1c1e22 });
const wall = (w, h, x, y, z, ry) => { const m = new THREE.Mesh(new THREE.PlaneGeometry(w, h), wallMat); m.position.set(x, y, z); m.rotation.y = ry; scene.add(m); return m; };
wall(length + 1, H, -W / 2, H / 2, -length / 2 + 0.5, Math.PI / 2);   // left
wall(length + 1, H, W / 2, H / 2, -length / 2 + 0.5, -Math.PI / 2);  // right
wall(W, H, 0, H / 2, -length, 0);                                     // far end
const ceiling = new THREE.Mesh(new THREE.PlaneGeometry(W, length + 1), new THREE.MeshStandardMaterial({ color: 0xffffff, roughness: 1 }));
ceiling.rotation.x = Math.PI / 2; ceiling.position.set(0, H, -length / 2 + 0.5); scene.add(ceiling);
const stripMat = new THREE.MeshBasicMaterial({ color: 0xffffff });
for (let z = -1; z > -length; z -= 3) { const s = new THREE.Mesh(new THREE.PlaneGeometry(0.14, 2.2), stripMat); s.rotation.x = Math.PI / 2; s.position.set(0, H - 0.01, z); scene.add(s); }
// A thin cyan line along the skirting, Ozman's colour.
const lineMat = new THREE.MeshBasicMaterial({ color: 0x08def4 });
for (const x of [-W / 2 + 0.01, W / 2 - 0.01]) { const l = new THREE.Mesh(new THREE.BoxGeometry(0.02, 0.04, length), lineMat); l.position.set(x, 0.12, -length / 2); scene.add(l); }

// The doorway with the shop's name above it.
const sign = (text, w, h, opts = {}) => canvasTexture(w, h, (g, cw, ch) => {
    g.fillStyle = opts.bg || '#0b1620'; g.fillRect(0, 0, cw, ch);
    g.fillStyle = opts.color || '#08def4'; g.textAlign = 'center'; g.textBaseline = 'middle'; g.direction = rtl ? 'rtl' : 'ltr';
    let size = opts.size || ch * 0.5;
    g.font = `900 ${size}px Cairo, sans-serif`;
    while (g.measureText(text).width > cw * 0.9 && size > 12) { size -= 2; g.font = `900 ${size}px Cairo, sans-serif`; }
    g.fillText(text, cw / 2, ch / 2 + 2);
});
const frameMat = new THREE.MeshStandardMaterial({ color: 0x0b1620, roughness: 0.4, metalness: 0.3 });
for (const x of [-W / 2 + 0.4, W / 2 - 0.4]) { const post = new THREE.Mesh(new THREE.BoxGeometry(0.25, H, 0.25), frameMat); post.position.set(x, H / 2, 0.2); scene.add(post); }
const header = new THREE.Mesh(new THREE.BoxGeometry(W, 0.6, 0.25), [frameMat, frameMat, frameMat, frameMat,
    new THREE.MeshBasicMaterial({ map: sign(data.shop?.name || '', 1400, 120) }), frameMat]);
header.position.set(0, H - 0.3, 0.2);
scene.add(header);

// ── Products on the walls ───────────────────────────────────────────────────
const pickables = [];
const spots = new Map();          // product id → where to stand and look
const sectionStarts = [];
const loader = new THREE.TextureLoader();
loader.setCrossOrigin('anonymous');
const placeholder = (name) => canvasTexture(512, 512, (g, w, h) => {
    g.fillStyle = '#dfe7ee'; g.fillRect(0, 0, w, h);
    g.fillStyle = '#7d93a3'; g.font = '900 220px Cairo, sans-serif'; g.textAlign = 'center'; g.textBaseline = 'middle';
    g.fillText((name || T.placeholder).trim().charAt(0), w / 2, h / 2 + 10);
});
// Photos are cropped square (like the cards on the site) so every frame looks the same.
const photo = (url, name) => new Promise((resolve) => {
    if (!url) { resolve(placeholder(name)); return; }
    const img = new Image();
    img.crossOrigin = 'anonymous';
    img.onload = () => resolve(canvasTexture(512, 512, (g, w, h) => {
        const s = Math.min(img.naturalWidth, img.naturalHeight);
        g.fillStyle = '#ffffff'; g.fillRect(0, 0, w, h);
        g.drawImage(img, (img.naturalWidth - s) / 2, (img.naturalHeight - s) / 2, s, s, 0, 0, w, h);
    }));
    img.onerror = () => resolve(placeholder(name));
    img.src = url;
});
const label = (p) => canvasTexture(640, 220, (g, w, h) => {
    g.fillStyle = '#ffffff'; g.fillRect(0, 0, w, h);
    g.fillStyle = '#08def4'; g.fillRect(0, h - 8, w, 8);
    g.direction = rtl ? 'rtl' : 'ltr'; g.textAlign = 'center'; g.textBaseline = 'middle';
    let name = p.name || '';
    g.font = '800 46px Cairo, sans-serif';
    while (g.measureText(name).width > w * 0.92 && name.length > 4) name = name.slice(0, -2);
    if (name !== p.name) name = name.trim() + '…';
    g.fillStyle = '#0b1620'; g.fillText(name, w / 2, 68);
    const sale = p.discount_price && p.final_price < p.price;
    g.font = '900 64px Cairo, sans-serif'; g.fillStyle = sale ? '#e2304a' : '#0a7fa0';
    g.fillText(money(p.final_price), w / 2 + (sale ? 70 : 0) * (rtl ? 1 : -1), 150);
    if (sale) {
        g.font = '700 40px Cairo, sans-serif'; g.fillStyle = '#8a97a3';
        const x = w / 2 - 150 * (rtl ? 1 : -1);
        g.fillText(money(p.price), x, 152);
        const tw = g.measureText(money(p.price)).width;
        g.strokeStyle = '#8a97a3'; g.lineWidth = 4; g.beginPath(); g.moveTo(x - tw / 2, 152); g.lineTo(x + tw / 2, 152); g.stroke();
    }
});

const gltf = new GLTFLoader();
const turning = [];
const frameBack = new THREE.MeshStandardMaterial({ color: 0xffffff, roughness: 0.6 });
const frameEdge = new THREE.MeshStandardMaterial({ color: 0x0b1620, roughness: 0.35, metalness: 0.4 });
const textures = [];

sections.forEach((section, si) => {
    const z0 = -si * BAY;
    sectionStarts.push(z0);
    // The section's name hangs across the hall.
    const board = new THREE.Mesh(new THREE.PlaneGeometry(3.2, 0.55), new THREE.MeshBasicMaterial({ map: sign(section.name, 900, 150), transparent: false }));
    board.position.set(0, H - 0.55, z0 - 0.6);
    scene.add(board);
    const wire = new THREE.Mesh(new THREE.CylinderGeometry(0.006, 0.006, 0.3), frameEdge);
    wire.position.set(0, H - 0.13, z0 - 0.6); scene.add(wire);

    let pedestal = false;
    section.products.forEach((p, i) => {
        const left = i % 2 === 0;
        const k = Math.floor(i / 2);
        if (k >= PER_WALL) return;
        const z = z0 - 1.6 - k * GAP;
        const x = left ? -W / 2 + 0.04 : W / 2 - 0.04;
        const facing = left ? Math.PI / 2 : -Math.PI / 2;
        const group = new THREE.Group();
        group.position.set(x, 0, z); group.rotation.y = facing; scene.add(group);
        const back = new THREE.Mesh(new THREE.BoxGeometry(1.2, 1.2, 0.06), [frameEdge, frameEdge, frameEdge, frameEdge, frameBack, frameEdge]);
        back.position.set(0, 1.62, 0.03); group.add(back);
        const art = new THREE.Mesh(new THREE.PlaneGeometry(1.05, 1.05), new THREE.MeshStandardMaterial({ color: 0xffffff, roughness: 0.5 }));
        art.position.set(0, 1.62, 0.065); group.add(art);
        textures.push(photo(p.image, p.name).then((tex) => { art.material.map = tex; art.material.needsUpdate = true; }));
        const tag = new THREE.Mesh(new THREE.PlaneGeometry(1.05, 0.36), new THREE.MeshBasicMaterial({ map: label(p) }));
        tag.position.set(0, 0.82, 0.05); group.add(tag);
        // A small shelf under the tag and a light above the frame.
        const shelf = new THREE.Mesh(new THREE.BoxGeometry(1.25, 0.04, 0.22), frameEdge); shelf.position.set(0, 0.6, 0.11); group.add(shelf);
        const lamp = new THREE.Mesh(new THREE.BoxGeometry(0.7, 0.03, 0.12), stripMat); lamp.position.set(0, 2.35, 0.1); group.add(lamp);
        for (const m of [art, tag, back]) { m.userData.product = p.id; pickables.push(m); }
        const stand = new THREE.Vector3(left ? -W / 2 + 2.1 : W / 2 - 2.1, 0, z);
        spots.set(p.id, { p, section: section.name, stand, yaw: left ? Math.PI / 2 : -Math.PI / 2, art });

        // The first product with a 3D model in a bay stands on a pedestal in the middle, turning.
        if (p.model && !pedestal) {
            pedestal = true;
            const base = new THREE.Mesh(new THREE.CylinderGeometry(0.45, 0.5, 0.8, 40), new THREE.MeshStandardMaterial({ color: 0xffffff, roughness: 0.3 }));
            base.position.set(0, 0.4, z0 - BAY / 2); scene.add(base);
            const ring = new THREE.Mesh(new THREE.TorusGeometry(0.47, 0.012, 8, 64), lineMat);
            ring.rotation.x = Math.PI / 2; ring.position.set(0, 0.8, z0 - BAY / 2); scene.add(ring);
            gltf.load(p.model, (model) => {
                const obj = model.scene;
                const box = new THREE.Box3().setFromObject(obj);
                const size = box.getSize(new THREE.Vector3());
                const scale = 0.9 / Math.max(size.x, size.y, size.z, 0.001);
                obj.scale.setScalar(scale);
                const c = box.getCenter(new THREE.Vector3()).multiplyScalar(scale);
                obj.position.set(-c.x, 0.8 - box.min.y * scale, -c.z);
                const holder = new THREE.Group(); holder.position.set(0, 0, z0 - BAY / 2); holder.add(obj); scene.add(holder);
                obj.traverse((m) => { if (m.isMesh) { m.userData.product = p.id; pickables.push(m); } });
                turning.push(holder);
            }, undefined, () => {});
        }
    });
});

// ── Moving around ───────────────────────────────────────────────────────────
const me = { x: 0, z: 6, yaw: 0, pitch: -0.04 };
let walk = null;     // {from, to, start, ms, onDone}
const clampX = (x) => Math.max(-W / 2 + 0.7, Math.min(W / 2 - 0.7, x));
const clampZ = (z) => Math.max(-length + 0.8, Math.min(6, z));
const ease = (t) => (t < 0.5 ? 4 * t * t * t : 1 - Math.pow(-2 * t + 2, 3) / 2);
const angle = (a) => Math.atan2(Math.sin(a), Math.cos(a));

function walkTo(x, z, yaw = null, onDone = null, speed = 2.6) {
    const to = { x: clampX(x), z: clampZ(z), yaw: yaw ?? me.yaw, pitch: -0.04 };
    const dist = Math.hypot(to.x - me.x, to.z - me.z);
    const turn = Math.abs(angle(to.yaw - me.yaw));
    const ms = reduced ? 1 : Math.max(450, (dist / speed) * 1000, turn * 420);
    walk = { from: { ...me }, to, start: performance.now(), ms, onDone };
    canvas.classList.add('walking');
}

function step(now) {
    if (!walk) return;
    const t = Math.min(1, (now - walk.start) / walk.ms);
    const e = ease(t);
    me.x = walk.from.x + (walk.to.x - walk.from.x) * e;
    me.z = walk.from.z + (walk.to.z - walk.from.z) * e;
    me.yaw = walk.from.yaw + angle(walk.to.yaw - walk.from.yaw) * e;
    me.pitch = walk.from.pitch + (walk.to.pitch - walk.from.pitch) * e;
    me.bob = reduced ? 0 : Math.sin(t * Math.PI * Math.max(2, Math.round(walk.ms / 280))) * 0.03 * Math.sin(t * Math.PI);
    if (t >= 1) { const done = walk.onDone; walk = null; me.bob = 0; canvas.classList.remove('walking'); done?.(); }
}

// Drag to look, tap the floor to walk there, tap a product to step up to it, wheel / arrows to move.
const ray = new THREE.Raycaster();
const pointer = new THREE.Vector2();
let drag = null;
canvas.addEventListener('pointerdown', (e) => { drag = { x: e.clientX, y: e.clientY, yaw: me.yaw, pitch: me.pitch, moved: 0 }; canvas.setPointerCapture(e.pointerId); hint(); });
canvas.addEventListener('pointermove', (e) => {
    if (!drag) return;
    const dx = e.clientX - drag.x, dy = e.clientY - drag.y;
    drag.moved = Math.max(drag.moved, Math.hypot(dx, dy));
    if (drag.moved < 6) return;
    walk = null; canvas.classList.remove('walking');
    me.yaw = drag.yaw + dx * 0.0055;
    me.pitch = Math.max(-0.55, Math.min(0.45, drag.pitch + dy * 0.004));
});
canvas.addEventListener('pointerup', (e) => {
    const tap = drag && drag.moved < 6;
    drag = null;
    if (!tap) return;
    pointer.set((e.clientX / innerWidth) * 2 - 1, -(e.clientY / innerHeight) * 2 + 1);
    ray.setFromCamera(pointer, camera);
    const hit = ray.intersectObjects([...pickables, floor], false)[0];
    if (!hit) return;
    if (hit.object.userData.product) { visit(hit.object.userData.product); return; }
    if (hit.object.userData.floor) { closeCard(); walkTo(hit.point.x, hit.point.z + 0.0); }
});
canvas.addEventListener('wheel', (e) => { e.preventDefault(); move(-Math.sign(e.deltaY) * 1.2); }, { passive: false });
addEventListener('keydown', (e) => {
    if (e.target.closest?.('input, textarea, [contenteditable]')) return;
    if (['ArrowUp', 'w', 'W'].includes(e.key)) move(1.4);
    else if (['ArrowDown', 's', 'S'].includes(e.key)) move(-1.4);
    else if (['ArrowLeft', 'a', 'A'].includes(e.key)) walkTo(me.x, me.z, me.yaw + 0.5);
    else if (['ArrowRight', 'd', 'D'].includes(e.key)) walkTo(me.x, me.z, me.yaw - 0.5);
    else if (e.key === 'Escape') closeCard();
});
function move(d) { walkTo(me.x - Math.sin(me.yaw) * d, me.z - Math.cos(me.yaw) * d, me.yaw, null, 3.2); }

const hintEl = $('roomHint');
let hinted = false;
function hint() { if (!hinted) { hinted = true; setTimeout(() => hintEl.classList.add('gone'), 2500); } }

// ── Sections bar and the product card ───────────────────────────────────────
const bar = $('roomSections');
sections.forEach((s, i) => {
    const b = Object.assign(document.createElement('button'), { type: 'button', textContent: s.name });
    b.addEventListener('click', () => { closeCard(); walkTo(0, sectionStarts[i] + 0.2, 0); });
    bar.append(b);
});
let current = -1;
function markSection() {
    const i = Math.max(0, Math.min(sections.length - 1, Math.floor((-me.z + 0.5) / BAY)));
    if (i === current || me.z > 0.5) return;
    current = i;
    [...bar.children].forEach((b, j) => b.setAttribute('aria-current', String(j === i)));
    // Scroll only the bar (scrollIntoView would shift the whole page sideways).
    const chip = bar.children[i];
    if (chip) bar.scrollTo({ left: chip.offsetLeft - (bar.clientWidth - chip.offsetWidth) / 2, behavior: reduced ? 'auto' : 'smooth' });
}

const card = $('roomCard');
let focused = null;
function visit(id) {
    const spot = spots.get(Number(id));
    if (!spot) return false;
    closeCard();
    walkTo(spot.stand.x, spot.stand.z, spot.yaw, () => showCard(spot));
    return true;
}
function showCard({ p, section, art }) {
    focused = { p, art };
    $('roomCardImg').src = p.image || '';
    $('roomCardImg').hidden = !p.image;
    $('roomCardSection').textContent = section;
    $('roomCardName').textContent = p.name;
    const sale = p.discount_price && p.final_price < p.price;
    $('roomCardPrice').innerHTML = '';
    $('roomCardPrice').append(Object.assign(document.createElement('bdi'), { textContent: money(p.final_price) }));
    if (sale) { const s = document.createElement('s'); s.append(Object.assign(document.createElement('bdi'), { textContent: money(p.price) })); $('roomCardPrice').append(s); }
    $('roomCardOpen').href = p.url;
    $('roomCardAr').hidden = !p.ar_url; if (p.ar_url) $('roomCardAr').href = p.ar_url;
    const add = $('roomCardAdd');
    add.disabled = false; add.hidden = false;
    $('roomCardMsg').textContent = p.has_options ? T.options : '';
    add.hidden = !!p.has_options;
    card.hidden = false;
}
function closeCard() { focused?.art?.material.emissive?.setHex(0x000000); card.hidden = true; focused = null; }
$('roomCardX').addEventListener('click', closeCard);
$('roomCardAdd').addEventListener('click', () => {
    if (!focused) return;
    const p = focused.p;
    const added = window.OzmanFulla?.add?.([{ product: p, shop: { id: data.shop.id, name: data.shop.name, type: data.shop.type }, qty: 1, url: p.url }]);
    $('roomCardMsg').textContent = added ? T.added : T.noBasket;
    if (added) $('roomCardAdd').disabled = true;
});

// Fulla takes the customer to a product in this room instead of leaving it.
addEventListener('ozfulla:open', (e) => {
    const d = e.detail || {};
    if (d.page === 'product' && spots.has(Number(d.id))) { e.preventDefault(); visit(d.id); }
    else if (d.page === 'shop' && Number(d.id) === Number(data.shop.id)) e.preventDefault();
});
window.OzmanRoom = { visit, sections: () => sections.map((s) => s.name) };

// ── Drawing ─────────────────────────────────────────────────────────────────
function resize() {
    renderer.setSize(innerWidth, innerHeight, false);
    camera.aspect = innerWidth / innerHeight;
    camera.fov = innerWidth < innerHeight ? 72 : 62;
    camera.updateProjectionMatrix();
}
addEventListener('resize', resize);
resize();

let last = performance.now();
function frame(now) {
    const dt = Math.min(0.05, (now - last) / 1000); last = now;
    step(now);
    camera.position.set(me.x, EYE + (me.bob || 0), me.z);
    camera.rotation.set(me.pitch, me.yaw, 0);
    for (const t of turning) t.rotation.y += dt * 0.6;
    // The product you're looking at glows a little.
    if (focused?.art) focused.art.material.emissive?.setHex(0x0a2a30);
    markSection();
    renderer.render(scene, camera);
    requestAnimationFrame(frame);
}

// Walk in through the door once the first photos are up.
(async () => {
    try { await document.fonts?.load?.('900 40px Cairo'); } catch (e) {}
    await Promise.race([Promise.all(textures.slice(0, 10)), new Promise((r) => setTimeout(r, 3500))]);
    $('roomLoading').hidden = true;
    requestAnimationFrame(frame);
    if (!sections.length) return;
    const welcome = $('roomWelcome');
    setTimeout(() => welcome.classList.add('gone'), 1400);
    walkTo(0, -1.2, 0, null, 2.2);
    // Opened from Fulla with ?product=ID: go straight to it.
    const asked = Number(new URLSearchParams(location.search).get('product'));
    if (asked) setTimeout(() => visit(asked), reduced ? 0 : 2600);
})();
