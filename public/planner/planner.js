/* The room planner of a furniture shop: a 3D room of the customer's own size. Pieces come in from the tray, are dragged
   on the floor, turned, recoloured, copied and removed; the total follows and the whole room is ordered at once.
   three.js 0.160 (MIT), from the site's own files. */
import * as THREE from 'three';
import { GLTFLoader } from 'three/addons/loaders/GLTFLoader.js';

const { shop, pieces: P, t: T } = JSON.parse(document.getElementById('plData').textContent);
const $ = (id) => document.getElementById(id);
const num = (v) => String(Math.round(Number(v) * 100) / 100);
const money = (v) => num(v) + ' ₪';
const phone = window.matchMedia('(max-width: 860px), (pointer: coarse)').matches;
const KEY = 'ozPlanner:' + shop;
const WALL = 2.6;

/* ---- what is saved: the room's size and what stands in it ---- */
const saved = (() => { try { return JSON.parse(localStorage.getItem(KEY) || 'null'); } catch (_) { return null; } })();
const room = { w: saved?.room?.w || 4, d: saved?.room?.d || 3.5 };
const items = []; // { uid, piece, group, x, z, turn, colour, half: {x, z} }
let uid = 0, picked = null;
const save = () => { try { localStorage.setItem(KEY, JSON.stringify({ room, items: items.map((i) => ({ id: i.piece.id, x: i.x, z: i.z, turn: i.turn, colour: i.colour })) })); } catch (_) {} };

/* ---- the scene ---- */
const canvas = $('plCanvas');
const renderer = new THREE.WebGLRenderer({ canvas, antialias: !phone, powerPreference: 'high-performance' });
renderer.outputColorSpace = THREE.SRGBColorSpace;
renderer.toneMapping = THREE.ACESFilmicToneMapping;
renderer.toneMappingExposure = 1.05;
const scene = new THREE.Scene();
scene.background = new THREE.Color('#f1eee8');
const camera = new THREE.PerspectiveCamera(38, 1, 0.1, 80);

// Soft light from every side, made from a tiny lit room (so cloth and wood show their shine without a big picture file).
{
    const studio = new THREE.Scene();
    const lit = (color, strength, w, h, x, y, z) => { const m = new THREE.Mesh(new THREE.PlaneGeometry(w, h), new THREE.MeshBasicMaterial({ color: new THREE.Color(color).multiplyScalar(strength), side: THREE.DoubleSide })); m.position.set(x, y, z); m.lookAt(0, 0, 0); studio.add(m); };
    studio.add(new THREE.Mesh(new THREE.BoxGeometry(12, 12, 12), new THREE.MeshBasicMaterial({ color: '#8f8a82', side: THREE.BackSide })));
    lit('#ffffff', 9, 6, 6, 0, 5.8, 0); lit('#fff3e0', 6, 5, 4, -5.8, 2, 2); lit('#e6f0ff', 4, 5, 4, 5.8, 2, -2); lit('#ffffff', 3, 5, 3, 0, 1, 5.8);
    const pmrem = new THREE.PMREMGenerator(renderer);
    scene.environment = pmrem.fromScene(studio, 0.04).texture;
    pmrem.dispose();
}
const sun = new THREE.DirectionalLight('#fff6e8', 1.1);
sun.position.set(3, 6, 4);
scene.add(sun);

// While something moves (a finger turns the view or drags a piece) the picture is drawn a little coarser, so it keeps
// up with the finger; a moment after it stops, it is drawn once more at full sharpness.
const sharp = Math.min(window.devicePixelRatio || 1, phone ? 1.5 : 2), coarse = Math.min(sharp, phone ? 1 : 1.25);
let dirty = true, ratio = sharp, calm = 0;
const draw = (moving = false) => {
    dirty = true;
    if (!moving) return;
    if (ratio !== coarse) { ratio = coarse; renderer.setPixelRatio(ratio); renderer.setSize(window.innerWidth, window.innerHeight, false); }
    clearTimeout(calm);
    calm = setTimeout(() => { ratio = sharp; renderer.setPixelRatio(ratio); renderer.setSize(window.innerWidth, window.innerHeight, false); dirty = true; }, 260);
};
const shell = new THREE.Group(); // floor, walls, sizes
scene.add(shell);
const stage = new THREE.Group(); // the pieces
scene.add(stage);

const label = (text) => {
    const c = document.createElement('canvas'); c.width = 256; c.height = 96;
    const g = c.getContext('2d');
    g.fillStyle = 'rgba(255, 255, 255, .94)'; g.beginPath(); g.roundRect(24, 22, 208, 52, 26); g.fill();
    g.strokeStyle = 'rgba(27, 26, 24, .16)'; g.lineWidth = 2; g.stroke();
    g.fillStyle = '#1b1a18'; g.font = '700 30px Cairo, system-ui, sans-serif'; g.textAlign = 'center'; g.textBaseline = 'middle'; g.fillText(text, 128, 50);
    const tex = new THREE.CanvasTexture(c); tex.colorSpace = THREE.SRGBColorSpace;
    const s = new THREE.Sprite(new THREE.SpriteMaterial({ map: tex, depthTest: false }));
    s.scale.set(0.8, 0.3, 1); s.renderOrder = 5;
    return s;
};
const floorTexture = () => {
    // Floor boards, one metre of them, repeated: drawn here, no picture file.
    const c = document.createElement('canvas'); c.width = c.height = 512;
    const g = c.getContext('2d');
    g.fillStyle = '#d9c7ac'; g.fillRect(0, 0, 512, 512);
    for (let i = 0; i < 4; i++) {
        g.fillStyle = ['#d6c3a6', '#dccbb1', '#d2bea0', '#dfcfb7'][i]; g.fillRect(0, i * 128, 512, 128);
        g.strokeStyle = 'rgba(90, 66, 40, .28)'; g.lineWidth = 2; g.strokeRect(0, i * 128, 512, 128);
        const cut = (i * 173) % 512; g.beginPath(); g.moveTo(cut, i * 128); g.lineTo(cut, i * 128 + 128); g.stroke();
    }
    const tex = new THREE.CanvasTexture(c); tex.colorSpace = THREE.SRGBColorSpace; tex.wrapS = tex.wrapT = THREE.RepeatWrapping; tex.anisotropy = 4;
    return tex;
};
const boards = floorTexture();
const walls = [];
const buildRoom = () => {
    shell.traverse((o) => { o.geometry?.dispose?.(); if (o.material && o.material.map !== boards) o.material.map?.dispose?.(); });
    shell.clear(); walls.length = 0;
    const { w, d } = room;
    boards.repeat.set(w, d);
    const floor = new THREE.Mesh(new THREE.PlaneGeometry(w, d), new THREE.MeshStandardMaterial({ map: boards, roughness: 0.75, metalness: 0 }));
    floor.rotation.x = -Math.PI / 2; shell.add(floor);
    const paint = new THREE.MeshStandardMaterial({ color: '#f4efe6', roughness: 0.95, side: THREE.DoubleSide });
    const skirt = new THREE.MeshStandardMaterial({ color: '#e2d9cb', roughness: 0.9 });
    // Four walls, each looking in; a wall between the eye and the room is hidden as the view turns.
    [[0, -d / 2, 0, w], [0, d / 2, Math.PI, w], [-w / 2, 0, Math.PI / 2, d], [w / 2, 0, -Math.PI / 2, d]].forEach(([x, z, turn, len]) => {
        const wall = new THREE.Group();
        const face = new THREE.Mesh(new THREE.PlaneGeometry(len, WALL), paint); face.position.y = WALL / 2; wall.add(face);
        const base = new THREE.Mesh(new THREE.BoxGeometry(len, 0.09, 0.02), skirt); base.position.set(0, 0.045, 0.01); wall.add(base);
        wall.position.set(x, 0, z); wall.rotation.y = turn;
        wall.userData.normal = new THREE.Vector3(0, 0, 1).applyAxisAngle(new THREE.Vector3(0, 1, 0), turn);
        shell.add(wall); walls.push(wall);
    });
    const a = label(`${num(w)} ${T.m}`); a.position.set(0, 0.02, d / 2 + 0.3); shell.add(a);
    const b = label(`${num(d)} ${T.m}`); b.position.set(w / 2 + 0.45, 0.02, 0); shell.add(b);
    $('plSizeText').textContent = `${num(w)} × ${num(d)} ${T.m}`;
    items.forEach(keepInside);
    stand();
    draw();
};

/* ---- looking around ---- */
const view = { turn: 0.7, tilt: 0.95, reach: 8, goTilt: null };
const place = () => {
    const y = 0.5;
    camera.position.set(Math.sin(view.turn) * Math.sin(view.tilt) * view.reach, y + Math.cos(view.tilt) * view.reach, Math.cos(view.turn) * Math.sin(view.tilt) * view.reach);
    camera.lookAt(0, y, 0);
    walls.forEach((wall) => { wall.visible = wall.userData.normal.dot(camera.position.clone().sub(wall.position)) > 0; });
};
// How far the eye stands so the whole room fits the screen, wide or tall.
const stand = () => {
    const up = camera.fov * Math.PI / 360, across = Math.atan(Math.tan(up) * camera.aspect);
    view.reach = Math.max(3, Math.hypot(room.w, room.d) / 2 / Math.sin(Math.min(up, across)) * 1.02);
};
const resize = () => {
    const w = window.innerWidth, h = window.innerHeight;
    renderer.setPixelRatio(ratio);
    renderer.setSize(w, h, false);
    camera.aspect = w / h;
    // A tall phone screen sees less across: stand further back there.
    camera.fov = w < h ? 52 : 38;
    // The pieces' panel covers a side of a wide screen or the bottom of a phone: the room is drawn in the middle of
    // what is left.
    const side = $('plSide').getBoundingClientRect();
    const beside = side.height > h * 0.8;
    const dock = beside ? 0 : side.height;
    document.body.style.setProperty('--dock', dock + 'px');
    document.body.style.setProperty('--side', (beside ? side.width : 0) + 'px');
    document.body.classList.toggle('pl-beside', beside);
    document.body.classList.toggle('pl-beside-left', beside && side.left < w / 2);
    camera.setViewOffset(w, h, beside ? Math.round(side.width / 2) * (side.left < w / 2 ? -1 : 1) : 0, beside ? 0 : Math.round(dock * 0.42), w, h);
    camera.updateProjectionMatrix();
    stand();
    draw();
};
window.addEventListener('resize', resize);

/* ---- pieces ---- */
const loader = new GLTFLoader();
const models = {}; // piece id -> promise of { scene, parser, variants }
const model = (piece) => models[piece.id] ||= new Promise((resolve, reject) => loader.load(piece.model, (gltf) => {
    const variants = (gltf.parser.json.extensions?.KHR_materials_variants?.variants || []).map((v) => v.name);
    resolve({ scene: gltf.scene, parser: gltf.parser, variants });
}, undefined, reject));

// A material whose map asks for a second set of texture coordinates on a mesh that has only one would not compile:
// such a map is read with the first set.
const MAPS = ['map', 'aoMap', 'lightMap', 'emissiveMap', 'normalMap', 'roughnessMap', 'metalnessMap', 'alphaMap', 'sheenColorMap', 'sheenRoughnessMap', 'clearcoatMap', 'clearcoatNormalMap', 'clearcoatRoughnessMap', 'specularColorMap', 'specularIntensityMap', 'transmissionMap', 'thicknessMap', 'iridescenceMap', 'anisotropyMap'];
// On a phone the costly parts of a material (cloth sheen, see-through leaves, lacquer) are left out: the piece looks
// nearly the same and the room turns smoothly.
const lighten = (material) => {
    if (!phone || material.userData.lightened) return;
    material.userData.lightened = true;
    if (material.transmission) { material.transmission = 0; material.thickness = 0; }
    if (material.sheen) material.sheen = 0;
    if (material.clearcoat) material.clearcoat = 0;
    if (material.iridescence) material.iridescence = 0;
    material.needsUpdate = true;
};
const safeMaterial = (mesh) => {
    if (!mesh.isMesh) return;
    (Array.isArray(mesh.material) ? mesh.material : [mesh.material]).forEach(lighten);
    if (mesh.geometry.attributes.uv1) return;
    const fix = (material) => {
        if (!MAPS.some((k) => material[k] && material[k].channel > 0)) return material;
        const own = material.clone();
        MAPS.forEach((k) => { if (own[k] && own[k].channel > 0) { own[k] = own[k].clone(); own[k].channel = 0; } });
        own.userData = { ...own.userData };
        return own;
    };
    mesh.material = Array.isArray(mesh.material) ? mesh.material.map(fix) : fix(mesh.material);
};
const shadowTexture = (() => {
    const c = document.createElement('canvas'); c.width = c.height = 128;
    const g = c.getContext('2d'), r = g.createRadialGradient(64, 64, 6, 64, 64, 62);
    r.addColorStop(0, 'rgba(40, 30, 20, .42)'); r.addColorStop(0.6, 'rgba(40, 30, 20, .16)'); r.addColorStop(1, 'rgba(40, 30, 20, 0)');
    g.fillStyle = r; g.fillRect(0, 0, 128, 128);
    return new THREE.CanvasTexture(c);
})();
const ring = new THREE.Mesh(new THREE.RingGeometry(0.94, 1, 64), new THREE.MeshBasicMaterial({ color: getComputedStyle(document.body).getPropertyValue('--pl-accent').trim() || '#a8502c', transparent: true, opacity: 0.95, depthTest: false }));
ring.rotation.x = -Math.PI / 2; ring.position.y = 0.012; ring.visible = false; ring.renderOrder = 3; scene.add(ring);

const paintColour = async (item, variant) => {
    const { parser, variants } = await model(item.piece);
    const index = variants.indexOf(variant);
    if (index < 0) return;
    const waits = [];
    item.group.traverse((mesh) => {
        const map = mesh.userData?.gltfExtensions?.KHR_materials_variants?.mappings;
        if (!mesh.isMesh || !map) return;
        const hit = map.find((m) => m.variants.includes(index));
        if (hit) waits.push(parser.getDependency('material', hit.material).then((material) => { mesh.material = material; safeMaterial(mesh); }));
    });
    await Promise.all(waits);
    item.colour = variant;
    draw();
};
const halves = (item) => {
    // Half of the floor the piece takes, as it is turned now.
    const c = Math.abs(Math.cos(item.turn)), s = Math.abs(Math.sin(item.turn));
    return { x: item.box.x / 2 * c + item.box.z / 2 * s, z: item.box.x / 2 * s + item.box.z / 2 * c };
};
function keepInside(item) {
    const half = halves(item);
    item.x = Math.max(-room.w / 2 + half.x, Math.min(room.w / 2 - half.x, item.x));
    item.z = Math.max(-room.d / 2 + half.z, Math.min(room.d / 2 - half.z, item.z));
    if (half.x * 2 > room.w) item.x = 0;
    if (half.z * 2 > room.d) item.z = 0;
    item.group.position.set(item.x, 0, item.z);
    item.group.rotation.y = item.turn;
    if (picked === item) { ring.position.set(item.x, 0.012, item.z); }
}
const addPiece = async (piece, at = null) => {
    const button = document.querySelector(`.pl-piece[data-piece="${piece.id}"]`);
    button?.classList.add('is-loading');
    if (!models[piece.id]) toast(T.loading);
    let source;
    try { source = await model(piece); } catch (_) { button?.classList.remove('is-loading'); delete models[piece.id]; return null; }
    button?.classList.remove('is-loading');
    const body = source.scene.clone(true);
    body.traverse(safeMaterial);
    // Each copy owns its materials' slots (a colour change on one must not repaint the others).
    const box = new THREE.Box3().setFromObject(body), size = box.getSize(new THREE.Vector3());
    // A model made from a photo has no real size: scale it to the size the shop wrote.
    const want = piece.size ? [[piece.size.w, size.x], [piece.size.d, size.z], [piece.size.h, size.y]].filter(([cm, m]) => cm && m > 0).map(([cm, m]) => cm / 100 / m) : [];
    const scale = want.length ? want.reduce((a, b) => a + b, 0) / want.length : 1;
    if (Math.abs(scale - 1) > 0.02) { body.scale.multiplyScalar(scale); box.setFromObject(body); box.getSize(size); }
    const centre = box.getCenter(new THREE.Vector3());
    body.position.x -= centre.x; body.position.z -= centre.z; body.position.y -= box.min.y;
    const group = new THREE.Group();
    group.add(body);
    const shade = new THREE.Mesh(new THREE.PlaneGeometry(size.x * 1.5, size.z * 1.5), new THREE.MeshBasicMaterial({ map: shadowTexture, transparent: true, depthWrite: false }));
    shade.rotation.x = -Math.PI / 2; shade.position.y = 0.006; group.add(shade);
    const item = { uid: ++uid, piece, group, box: { x: size.x, y: size.y, z: size.z }, x: 0, z: 0, turn: 0, colour: null };
    group.userData.item = item;
    if (at) { item.x = at.x; item.z = at.z; item.turn = at.turn || 0; }
    else {
        // A free place: the spot nearest the middle where the piece's floor does not cross another piece's.
        const half = { x: size.x / 2, z: size.z / 2 }, gap = 0.08;
        const clear = (x, z) => !items.some((o) => { const h = halves(o); return Math.abs(o.x - x) < h.x + half.x + gap && Math.abs(o.z - z) < h.z + half.z + gap; });
        let best = null;
        for (let x = -room.w / 2 + half.x; x <= room.w / 2 - half.x + 0.001; x += 0.2) {
            for (let z = -room.d / 2 + half.z; z <= room.d / 2 - half.z + 0.001; z += 0.2) {
                // Along the back wall first, from its middle outwards, then row by row towards the front: the room fills like a room, not a pile.
                const cost = (z + room.d / 2) + Math.abs(x) * 0.3;
                if (clear(x, z) && (!best || cost < best.cost)) best = { x, z, cost };
            }
        }
        if (best) { item.x = best.x; item.z = best.z; } else toast(T.full);
    }
    stage.add(group);
    items.push(item);
    keepInside(item);
    const first = at?.colour || piece.colours[0]?.variant;
    if (first) await paintColour(item, first);
    if (item.box.x > room.w + 0.01 && item.box.z > room.w + 0.01 || Math.min(item.box.x, item.box.z) > Math.min(room.w, room.d) + 0.01) toast(T.outside);
    if (!at) pick(item);
    tally(); save(); draw();
    return item;
};
const removeItem = (item) => {
    stage.remove(item.group);
    items.splice(items.indexOf(item), 1);
    if (picked === item) pick(null);
    tally(); save(); draw();
};

/* ---- the piece in hand ---- */
function pick(item) {
    picked = item;
    ring.visible = !!item;
    $('plTools').hidden = !item;
    if (!item) { draw(); return; }
    const r = Math.max(item.box.x, item.box.z) / 2 + 0.12;
    ring.scale.setScalar(r); ring.position.set(item.x, 0.012, item.z);
    $('plToolsName').textContent = item.piece.name;
    const colours = $('plColours');
    colours.replaceChildren();
    item.piece.colours.forEach((c) => {
        const b = Object.assign(document.createElement('button'), { type: 'button' });
        b.style.setProperty('--c', c.hex || '#999'); b.setAttribute('aria-label', c.name || c.variant); b.title = c.name || c.variant;
        b.classList.toggle('on', c.variant === item.colour);
        b.onclick = async () => { await paintColour(item, c.variant); [...colours.children].forEach((x) => x.classList.toggle('on', x === b)); tally(); save(); };
        colours.append(b);
    });
    draw();
}
$('plTurnL').onclick = () => { if (picked) { picked.turn += Math.PI / 4; keepInside(picked); save(); draw(); } };
$('plTurnR').onclick = () => { if (picked) { picked.turn -= Math.PI / 4; keepInside(picked); save(); draw(); } };
$('plCopy').onclick = async () => { if (picked) { const from = picked; const copy = await addPiece(from.piece); if (copy) { copy.turn = from.turn; if (from.colour) await paintColour(copy, from.colour); keepInside(copy); pick(copy); tally(); save(); } } };
$('plRemove').onclick = () => { if (picked) removeItem(picked); };

/* ---- fingers and mouse: a piece is dragged on the floor, the background turns the view, two fingers or the wheel come closer ---- */
const ray = new THREE.Raycaster(), floorPlane = new THREE.Plane(new THREE.Vector3(0, 1, 0), 0), point = new THREE.Vector2(), hit = new THREE.Vector3();
const touches = new Map();
let drag = null, moved = 0, pinch = 0;
const aim = (e) => { point.set((e.clientX / window.innerWidth) * 2 - 1, -(e.clientY / window.innerHeight) * 2 + 1); ray.setFromCamera(point, camera); };
const under = (e) => {
    aim(e);
    const hits = ray.intersectObjects(stage.children, true);
    for (const h of hits) { let o = h.object; while (o && !o.userData.item) o = o.parent; if (o) return o.userData.item; }
    return null;
};
canvas.addEventListener('pointerdown', (e) => {
    canvas.setPointerCapture(e.pointerId);
    touches.set(e.pointerId, { x: e.clientX, y: e.clientY });
    $('plHint').classList.add('off');
    if (touches.size === 2) { const [a, b] = [...touches.values()]; pinch = Math.hypot(a.x - b.x, a.y - b.y); drag = null; return; }
    moved = 0;
    const item = under(e);
    if (item) {
        pick(item);
        ray.ray.intersectPlane(floorPlane, hit);
        drag = { item, dx: item.x - hit.x, dz: item.z - hit.z };
    } else drag = { look: true, x: e.clientX, y: e.clientY };
    canvas.classList.add('is-drag');
});
canvas.addEventListener('pointermove', (e) => {
    if (!touches.has(e.pointerId)) return;
    const before = touches.get(e.pointerId);
    touches.set(e.pointerId, { x: e.clientX, y: e.clientY });
    if (touches.size === 2) {
        const [a, b] = [...touches.values()], now = Math.hypot(a.x - b.x, a.y - b.y);
        if (pinch) { view.reach = Math.max(2.5, Math.min(40, view.reach * pinch / now)); draw(true); }
        pinch = now;
        return;
    }
    if (!drag) return;
    moved += Math.abs(e.clientX - before.x) + Math.abs(e.clientY - before.y);
    if (drag.item) {
        aim(e);
        if (ray.ray.intersectPlane(floorPlane, hit)) { drag.item.x = hit.x + drag.dx; drag.item.z = hit.z + drag.dz; keepInside(drag.item); draw(true); }
    } else {
        view.turn -= (e.clientX - before.x) * 0.006;
        view.tilt = Math.max(0.05, Math.min(1.45, view.tilt - (e.clientY - before.y) * 0.005));
        view.goTilt = null;
        draw(true);
    }
});
const lift = (e) => {
    touches.delete(e.pointerId);
    pinch = 0;
    canvas.classList.remove('is-drag');
    if (drag?.item) save();
    // A press on the bare floor, without a drag, lets go of the piece in hand.
    if (drag?.look && moved < 6) pick(null);
    drag = null;
};
canvas.addEventListener('pointerup', lift);
canvas.addEventListener('pointercancel', lift);
canvas.addEventListener('wheel', (e) => { e.preventDefault(); view.reach = Math.max(2.5, Math.min(40, view.reach * (1 + e.deltaY * 0.001))); draw(true); }, { passive: false });
const lookFrom = (top) => {
    $('plTop').classList.toggle('on', top); $('plView3d').classList.toggle('on', !top);
    view.goTilt = top ? 0.05 : 0.95;
    draw();
};
$('plTop').onclick = () => lookFrom(true);
$('plView3d').onclick = () => lookFrom(false);
// The pieces of one section at a time.
$('plChips')?.addEventListener('click', (e) => {
    const chip = e.target.closest('[data-section]');
    if (!chip) return;
    [...$('plChips').children].forEach((c) => c.classList.toggle('on', c === chip));
    document.querySelectorAll('.pl-piece').forEach((piece) => { piece.hidden = chip.dataset.section !== '' && piece.dataset.section !== chip.dataset.section; });
    $('plTray').scrollTo({ top: 0, left: 0 });
});

/* ---- the tray, the total, the order ---- */
let toastTimer;
function toast(text) { const el = $('plToast'); el.textContent = text; el.classList.add('on'); clearTimeout(toastTimer); toastTimer = setTimeout(() => el.classList.remove('on'), 1900); }
const colourName = (item) => item.piece.colours.find((c) => c.variant === item.colour)?.name || null;
const lines = () => {
    const out = [];
    items.forEach((item) => {
        const color = colourName(item), old = out.find((l) => l.id === item.piece.id && l.color === color);
        if (old) old.qty += 1; else out.push({ id: item.piece.id, name: item.piece.name, price: item.piece.price, qty: 1, color, image: item.piece.image });
    });
    return out;
};
function tally() {
    const total = items.reduce((sum, i) => sum + i.piece.price, 0);
    $('plCount').textContent = items.length;
    $('plTotal').textContent = money(total);
    $('plOrder').disabled = !items.length;
}
$('plTray').addEventListener('click', (e) => { const b = e.target.closest('[data-piece]'); if (b && P[b.dataset.piece]) addPiece(P[b.dataset.piece]); });
const layers = [$('plSetup'), $('plSheet')];
layers.forEach((layer) => layer.addEventListener('click', (e) => { if ((e.target === layer && layer !== $('plSetup')) || e.target.closest('[data-close]')) layer.hidden = true; }));
$('plOrder').onclick = () => {
    const list = $('plLines');
    list.replaceChildren();
    lines().forEach((l) => {
        const row = document.createElement('div'); row.className = 'pl-line';
        const img = Object.assign(document.createElement('img'), { src: l.image || '', alt: '' });
        const words = document.createElement('div');
        words.append(Object.assign(document.createElement('b'), { textContent: l.name }), Object.assign(document.createElement('small'), { textContent: [l.color, l.qty > 1 ? '× ' + l.qty : null].filter(Boolean).join(' · ') }));
        row.append(img, words, Object.assign(document.createElement('strong'), { textContent: money(l.price * l.qty) }));
        list.append(row);
    });
    $('plSheetTotal').textContent = $('plTotal').textContent;
    $('plSheet').hidden = false;
};
$('sendOrder').onclick = () => {
    const name = $('customerName').value.trim(), tel = $('customerPhone').value.trim();
    if (!name || !tel) { toast(T.need); (name ? $('customerPhone') : $('customerName')).focus(); return; }
    window.OzmanSaveCatalogOrder?.(lines(), name, tel, $('sendOrder'));
};
$('plSize').onclick = () => { $('plW').value = Math.round(room.w * 100); $('plD').value = Math.round(room.d * 100); $('plClear').hidden = !items.length; $('plSetup').hidden = false; };
$('plClear').onclick = () => { [...items].forEach(removeItem); $('plSetup').hidden = true; };
$('plSetupForm').addEventListener('submit', (e) => {
    e.preventDefault();
    room.w = Math.max(1.5, Math.min(12, Number($('plW').value) / 100 || 4));
    room.d = Math.max(1.5, Math.min(12, Number($('plD').value) / 100 || 3.5));
    $('plSetup').hidden = true;
    buildRoom(); save();
});

/* ---- drawing: only when something changed (a still room costs a phone nothing) ---- */
const loop = () => {
    requestAnimationFrame(loop);
    if (view.goTilt !== null) {
        view.tilt += (view.goTilt - view.tilt) * 0.14;
        if (Math.abs(view.goTilt - view.tilt) < 0.004) { view.tilt = view.goTilt; view.goTilt = null; }
        dirty = true;
    }
    if (!dirty) return;
    dirty = false;
    place();
    renderer.render(scene, camera);
};

/* ---- start ---- */
resize();
buildRoom();
tally();
loop();
if (saved?.items?.length) {
    // The room as it was left. Pieces the shop no longer has are skipped.
    (async () => { for (const old of saved.items) if (P[old.id]) await addPiece(P[old.id], old); pick(null); })();
} else if (!saved) {
    $('plW').value = 400; $('plD').value = 350;
    $('plSetup').hidden = false;
}
setTimeout(() => $('plHint').classList.add('off'), 9000);
// For the page's own tests and for the assistant: what is in the room, and the same actions as the buttons.
// Where a piece is on the screen (for tests and for pointing at it).
const screenOf = (item) => { place(); camera.updateMatrixWorld(); const v = new THREE.Vector3(item.x, Math.min(0.35, item.box.y / 2), item.z).project(camera); return [Math.round((v.x + 1) / 2 * window.innerWidth), Math.round((1 - v.y) / 2 * window.innerHeight)]; };
window.OzPlanner = { screenOf, room, items, add: (id) => (P[id] ? addPiece(P[id]) : null), pick, remove: removeItem, paint: paintColour, lines, view, draw, rebuild: buildRoom };
