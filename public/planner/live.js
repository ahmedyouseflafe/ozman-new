/* The room designer inside the camera (a trial). The shop's 3D pieces stand in the customer's real room: several at
   once, each dragged with one finger and turned with two, recoloured, removed; the total follows and all are ordered
   together. The camera and the tracking of the room come from the 8th Wall XR Engine (free binary under Niantic
   Spatial's XR Engine License, loaded in its original form), which works in the page on iPhone and Android alike.
   three.js 0.160 (MIT) from the site's own files. */
import * as THREE from 'three';
import { GLTFLoader } from 'three/addons/loaders/GLTFLoader.js';

const { pieces: P, engine, extras, coaching, t: T } = JSON.parse(document.getElementById('lvData').textContent);
const $ = (id) => document.getElementById(id);
const num = (v) => String(Math.round(Number(v) * 100) / 100);
const money = (v) => num(v) + ' ₪';
// Sizes come from the height a phone is usually held at (about 1.3 m), which needs no warming up. With ?scale=absolute the
// engine measures the room itself: true to the centimetre, after the customer has moved the phone around for a moment.
const measured = new URLSearchParams(location.search).get('scale') === 'absolute';
const state = (text) => { $('lvState').textContent = text; };
// The engine could not have the phone's motion sensors (or its camera): say what to do about it, in the customer's words.
const refused = (error) => {
    if (error?.type !== 'permission') return false;
    const why = $('lvWhy');
    why.textContent = String(error.permission || '').includes('device') ? T.sensorsDead : T.cameraOff;
    why.hidden = false;
    $('lvIntro').hidden = false; $('lvStart').disabled = false;
    document.getElementById('loadingContainer')?.remove();
    return true;
};
const tell = (error) => { window.__lvError = error; refused(error); let text = error?.message || error?.type || error?.name; if (!text) { try { text = JSON.stringify(error); } catch (_) { text = String(error); } } state('error: ' + String(text).slice(0, 90)); };
const hint = (text) => { const el = $('lvHint'); el.textContent = text || ''; el.classList.toggle('off', !text); };
let toastTimer;
const toast = (text) => { const el = $('plToast'); el.textContent = text; el.classList.add('on'); clearTimeout(toastTimer); toastTimer = setTimeout(() => el.classList.remove('on'), 2200); };
// Anything that goes wrong is written on the screen: this page can only be tried on a real phone.
window.addEventListener('error', (e) => tell(e.error || e.message));
window.addEventListener('unhandledrejection', (e) => tell(e.reason));

const script = (src, attrs = {}) => new Promise((resolve, reject) => {
    const el = document.createElement('script');
    el.src = src; el.crossOrigin = 'anonymous';
    Object.entries(attrs).forEach(([k, v]) => el.setAttribute(k, v));
    el.onload = resolve; el.onerror = () => reject(new Error('could not load ' + src.split('/').pop()));
    document.head.append(el);
});

/* ---- pieces ---- */
const loader = new GLTFLoader();
const models = {};
const model = (piece) => models[piece.id] ||= new Promise((resolve, reject) => loader.load(piece.model, (gltf) => {
    resolve({ scene: gltf.scene, parser: gltf.parser, variants: (gltf.parser.json.extensions?.KHR_materials_variants?.variants || []).map((v) => v.name) });
}, undefined, reject));
const MAPS = ['map', 'aoMap', 'lightMap', 'emissiveMap', 'normalMap', 'roughnessMap', 'metalnessMap', 'alphaMap', 'sheenColorMap', 'sheenRoughnessMap', 'clearcoatMap', 'clearcoatNormalMap', 'clearcoatRoughnessMap', 'specularColorMap', 'specularIntensityMap', 'transmissionMap', 'thicknessMap'];
const prepare = (mesh) => {
    if (!mesh.isMesh) return;
    const fix = (material) => {
        // The camera picture is drawn every frame too: the costly parts of a material are left out here.
        if (!material.userData.light) { material.userData.light = true; if (material.transmission) material.transmission = 0; if (material.sheen) material.sheen = 0; if (material.clearcoat) material.clearcoat = 0; material.needsUpdate = true; }
        if (mesh.geometry.attributes.uv1 || !MAPS.some((k) => material[k] && material[k].channel > 0)) return material;
        const own = material.clone(); own.userData = { ...own.userData };
        MAPS.forEach((k) => { if (own[k] && own[k].channel > 0) { own[k] = own[k].clone(); own[k].channel = 0; } });
        return own;
    };
    mesh.material = Array.isArray(mesh.material) ? mesh.material.map(fix) : fix(mesh.material);
};
const items = [];
let scene = null, camera = null, picked = null, floorY = null, ring = null, reticle = null, draw = () => {};

const paint = async (item, variant) => {
    const { parser, variants } = await model(item.piece);
    const index = variants.indexOf(variant);
    if (index < 0) return;
    const waits = [];
    item.group.traverse((mesh) => {
        const map = mesh.userData?.gltfExtensions?.KHR_materials_variants?.mappings;
        const hit = mesh.isMesh && map && map.find((m) => m.variants.includes(index));
        if (hit) waits.push(parser.getDependency('material', hit.material).then((material) => { mesh.material = material; prepare(mesh); }));
    });
    await Promise.all(waits);
    item.colour = variant;
};
const shadowTexture = (() => {
    const c = document.createElement('canvas'); c.width = c.height = 128;
    const g = c.getContext('2d'), r = g.createRadialGradient(64, 64, 6, 64, 64, 62);
    r.addColorStop(0, 'rgba(0, 0, 0, .5)'); r.addColorStop(0.6, 'rgba(0, 0, 0, .18)'); r.addColorStop(1, 'rgba(0, 0, 0, 0)');
    g.fillStyle = r; g.fillRect(0, 0, 128, 128);
    return new THREE.CanvasTexture(c);
})();
const tally = () => {
    $('lvCount').textContent = items.length;
    $('lvTotal').textContent = money(items.reduce((sum, i) => sum + i.piece.price, 0));
    $('lvOrder').disabled = !items.length;
};
const pick = (item) => {
    picked = item;
    ring.visible = !!item;
    $('lvTools').hidden = !item;
    if (!item) return;
    ring.scale.setScalar(Math.max(item.box.x, item.box.z) / 2 + 0.1);
    ring.position.copy(item.group.position); ring.position.y += 0.01;
    $('lvToolsName').textContent = item.piece.name;
    const colours = $('lvColours');
    colours.replaceChildren();
    item.piece.colours.forEach((c) => {
        const b = Object.assign(document.createElement('button'), { type: 'button' });
        b.style.setProperty('--c', c.hex || '#999'); b.setAttribute('aria-label', c.name || c.variant);
        b.classList.toggle('on', c.variant === item.colour);
        b.onclick = async () => { await paint(item, c.variant); [...colours.children].forEach((x) => x.classList.toggle('on', x === b)); };
        colours.append(b);
    });
};
const addPiece = async (piece) => {
    if (!reticle?.visible) { toast(T.noFloor); return; }
    const spot = reticle.position.clone();
    const button = document.querySelector(`.pl-piece[data-piece="${piece.id}"]`);
    button?.classList.add('is-loading');
    if (!models[piece.id]) toast(T.loading);
    let source;
    try { source = await model(piece); } catch (e) { delete models[piece.id]; button?.classList.remove('is-loading'); state('error: model'); return; }
    button?.classList.remove('is-loading');
    const body = source.scene.clone(true);
    body.traverse(prepare);
    const box = new THREE.Box3().setFromObject(body), size = box.getSize(new THREE.Vector3());
    const want = piece.size ? [[piece.size.w, size.x], [piece.size.d, size.z], [piece.size.h, size.y]].filter(([cm, m]) => cm && m > 0).map(([cm, m]) => cm / 100 / m) : [];
    const scale = want.length ? want.reduce((a, b) => a + b, 0) / want.length : 1;
    if (Math.abs(scale - 1) > 0.02) { body.scale.multiplyScalar(scale); box.setFromObject(body); box.getSize(size); }
    const centre = box.getCenter(new THREE.Vector3());
    body.position.x -= centre.x; body.position.z -= centre.z; body.position.y -= box.min.y;
    const group = new THREE.Group();
    group.add(body);
    const shade = new THREE.Mesh(new THREE.PlaneGeometry(size.x * 1.5, size.z * 1.5), new THREE.MeshBasicMaterial({ map: shadowTexture, transparent: true, depthWrite: false }));
    shade.rotation.x = -Math.PI / 2; shade.position.y = 0.004; group.add(shade);
    // The first piece fixes where the floor is: every piece after it, and every drag, stays on that floor.
    if (floorY === null) floorY = spot.y;
    group.position.set(spot.x, floorY, spot.z);
    // Its front towards the customer.
    group.rotation.y = Math.atan2(camera.position.x - spot.x, camera.position.z - spot.z);
    const item = { piece, group, box: { x: size.x, y: size.y, z: size.z }, colour: null };
    group.userData.item = item;
    scene.add(group);
    items.push(item);
    if (piece.colours[0]) await paint(item, piece.colours[0].variant);
    pick(item);
    tally();
    hint(T.help);
};

/* ---- where a point of the screen meets the floor ---- */
const ray = new THREE.Raycaster(), point = new THREE.Vector2(), plane = new THREE.Plane(new THREE.Vector3(0, 1, 0), 0), meet = new THREE.Vector3();
const floorAt = (clientX, clientY) => {
    const x = clientX / window.innerWidth, y = clientY / window.innerHeight;
    if (floorY !== null || !measured) {
        point.set(x * 2 - 1, -(y * 2 - 1));
        ray.setFromCamera(point, camera);
        plane.constant = -(floorY ?? 0);
        return ray.ray.intersectPlane(plane, meet) && meet.distanceTo(camera.position) < 12 ? meet.clone() : null;
    }
    // Before the floor is fixed: ask the engine what the camera sees there.
    const hits = window.XR8.XrController.hitTest(x, y, ['DETECTED_SURFACE', 'ESTIMATED_SURFACE', 'FEATURE_POINT']);
    const hit = hits.find((h) => h.position && h.position.y < camera.position.y - 0.3);
    return hit ? new THREE.Vector3(hit.position.x, hit.position.y, hit.position.z) : null;
};

/* ---- the engine's part: our scene drawn over the camera picture ---- */
const roomModule = () => ({
    name: 'ozman-room',
    // Written on the screen as it goes, so a trial on a real phone tells us how far it got.
    onBeforeRun: () => state('engine starting'),
    onCameraStatusChange: ({ status }) => state('camera: ' + status),
    onException: tell,
    onStart: () => {
        let renderer;
        ({ scene, camera, renderer } = window.XR8.Threejs.xrScene());
        // Soft light from every side, made from a tiny lit room: cloth and wood show their colour and shine.
        try {
            const studio = new THREE.Scene();
            const lit = (color, strength, w, h, x, y, z) => { const m = new THREE.Mesh(new THREE.PlaneGeometry(w, h), new THREE.MeshBasicMaterial({ color: new THREE.Color(color).multiplyScalar(strength), side: THREE.DoubleSide })); m.position.set(x, y, z); m.lookAt(0, 0, 0); studio.add(m); };
            studio.add(new THREE.Mesh(new THREE.BoxGeometry(12, 12, 12), new THREE.MeshBasicMaterial({ color: '#8f8a82', side: THREE.BackSide })));
            lit('#ffffff', 9, 6, 6, 0, 5.8, 0); lit('#fff3e0', 6, 5, 4, -5.8, 2, 2); lit('#e6f0ff', 4, 5, 4, 5.8, 2, -2); lit('#ffffff', 3, 5, 3, 0, 1, 5.8);
            const pmrem = new THREE.PMREMGenerator(renderer);
            scene.environment = pmrem.fromScene(studio, 0.04).texture;
            pmrem.dispose();
            renderer.outputColorSpace = THREE.SRGBColorSpace;
        } catch (e) { tell(e); }
        const sun = new THREE.DirectionalLight('#fff4e2', 1.1); sun.position.set(2, 5, 3); scene.add(sun);
        const accent = getComputedStyle(document.body).getPropertyValue('--pl-accent').trim() || '#a8502c';
        ring = new THREE.Mesh(new THREE.RingGeometry(0.94, 1, 64), new THREE.MeshBasicMaterial({ color: accent, transparent: true, opacity: 0.95, depthTest: false }));
        ring.rotation.x = -Math.PI / 2; ring.visible = false; ring.renderOrder = 3; scene.add(ring);
        reticle = new THREE.Mesh(new THREE.RingGeometry(0.16, 0.2, 48), new THREE.MeshBasicMaterial({ color: '#ffffff', transparent: true, opacity: 0.95, depthTest: false }));
        reticle.rotation.x = -Math.PI / 2; reticle.visible = false; reticle.renderOrder = 4; scene.add(reticle);
        // The phone starts about as high as a hand holds it; the engine then follows it through the room.
        camera.position.set(0, 1.3, 0);
        window.XR8.XrController.updateCameraProjectionMatrix({ origin: camera.position, facing: camera.quaternion });
        $('lvDock').hidden = false;
        hint(T.aim);
        state(measured ? 'camera on · measuring' : 'camera on');
    },
    onUpdate: () => {
        if (!camera) return;
        // The small white circle shows where the next piece will stand: the middle of the screen, on the floor.
        const at = floorAt(window.innerWidth / 2, window.innerHeight * 0.55);
        reticle.visible = !!at && !drag;
        if (at) { reticle.position.copy(at); reticle.position.y += 0.005; if (!items.length) hint(T.pickPiece); }
        if (picked) { ring.position.copy(picked.group.position); ring.position.y += 0.01; }
    },
    listeners: [
        { event: 'reality.trackingstatus', process: ({ detail }) => state('tracking: ' + String(detail.status || '').toLowerCase() + (detail.reason && detail.reason !== 'UNSPECIFIED' ? ' (' + String(detail.reason).toLowerCase() + ')' : '')) },
    ],
});

/* ---- fingers: one drags the piece under it along the floor, two turn the piece in hand ---- */
const canvas = $('lvCanvas');
const fingers = new Map();
let drag = null, twist = null, moved = 0;
const under = (e) => {
    point.set((e.clientX / window.innerWidth) * 2 - 1, -((e.clientY / window.innerHeight) * 2 - 1));
    ray.setFromCamera(point, camera);
    for (const h of ray.intersectObjects(items.map((i) => i.group), true)) { let o = h.object; while (o && !o.userData.item) o = o.parent; if (o) return o.userData.item; }
    return null;
};
const angle = () => { const [a, b] = [...fingers.values()]; return Math.atan2(b.y - a.y, b.x - a.x); };
canvas.addEventListener('pointerdown', (e) => {
    if (!camera) return;
    canvas.setPointerCapture?.(e.pointerId);
    fingers.set(e.pointerId, { x: e.clientX, y: e.clientY });
    if (fingers.size === 2) { drag = null; twist = picked ? { from: angle(), turn: picked.group.rotation.y } : null; return; }
    moved = 0;
    const item = under(e);
    if (item) {
        pick(item);
        const at = floorAt(e.clientX, e.clientY);
        drag = { item, dx: at ? item.group.position.x - at.x : 0, dz: at ? item.group.position.z - at.z : 0 };
    } else drag = { bare: true };
});
canvas.addEventListener('pointermove', (e) => {
    if (!fingers.has(e.pointerId)) return;
    const before = fingers.get(e.pointerId);
    fingers.set(e.pointerId, { x: e.clientX, y: e.clientY });
    moved += Math.abs(e.clientX - before.x) + Math.abs(e.clientY - before.y);
    if (fingers.size === 2) { if (twist && picked) picked.group.rotation.y = twist.turn - (angle() - twist.from); return; }
    if (!drag?.item) return;
    const at = floorAt(e.clientX, e.clientY);
    if (at) drag.item.group.position.set(at.x + drag.dx, floorY ?? at.y, at.z + drag.dz);
});
const lift = (e) => {
    fingers.delete(e.pointerId);
    twist = null;
    if (drag?.bare && moved < 8) pick(null);
    drag = null;
};
canvas.addEventListener('pointerup', lift);
canvas.addEventListener('pointercancel', lift);

/* ---- the tray, the total, the order ---- */
$('lvTray').addEventListener('click', (e) => { const b = e.target.closest('[data-piece]'); if (b && P[b.dataset.piece] && camera) addPiece(P[b.dataset.piece]); });
$('lvRemove').onclick = () => { if (!picked) return; scene.remove(picked.group); items.splice(items.indexOf(picked), 1); pick(null); tally(); if (!items.length) floorY = null; };
const lines = () => {
    const out = [];
    items.forEach((item) => {
        const color = item.piece.colours.find((c) => c.variant === item.colour)?.name || null, old = out.find((l) => l.id === item.piece.id && l.color === color);
        if (old) old.qty += 1; else out.push({ id: item.piece.id, name: item.piece.name, price: item.piece.price, qty: 1, color, image: item.piece.image });
    });
    return out;
};
$('lvSheet').addEventListener('click', (e) => { if (e.target === $('lvSheet') || e.target.closest('[data-close]')) $('lvSheet').hidden = true; });
$('lvOrder').onclick = () => {
    const list = $('lvLines');
    list.replaceChildren();
    lines().forEach((l) => {
        const row = document.createElement('div'); row.className = 'pl-line';
        const words = document.createElement('div');
        words.append(Object.assign(document.createElement('b'), { textContent: l.name }), Object.assign(document.createElement('small'), { textContent: [l.color, l.qty > 1 ? '× ' + l.qty : null].filter(Boolean).join(' · ') }));
        row.append(Object.assign(document.createElement('img'), { src: l.image || '', alt: '' }), words, Object.assign(document.createElement('strong'), { textContent: money(l.price * l.qty) }));
        list.append(row);
    });
    $('lvSheetTotal').textContent = $('lvTotal').textContent;
    $('lvSheet').hidden = false;
};
$('sendOrder').onclick = () => {
    const name = $('customerName').value.trim(), tel = $('customerPhone').value.trim();
    if (!name || !tel) { toast(T.need); (name ? $('customerPhone') : $('customerName')).focus(); return; }
    window.OzmanSaveCatalogOrder?.(lines(), name, tel, $('sendOrder'));
};

/* ---- start: only after a press, so the phone may ask for the camera and for its motion sensors ---- */
const run = () => {
    const XR8 = window.XR8, extra = window.XRExtras;
    state('engine loaded');
    XR8.XrController.configure(measured ? { scale: 'absolute' } : {});
    XR8.addCameraPipelineModules([
        XR8.GlTextureRenderer.pipelineModule(),
        XR8.Threejs.pipelineModule(),
        XR8.XrController.pipelineModule(),
        // FullWindowCanvas keeps the camera picture the size of the screen (and of the phone when it is turned).
        ...(extra ? [extra.FullWindowCanvas.pipelineModule(), extra.AlmostThere.pipelineModule(), extra.Loading.pipelineModule(), extra.RuntimeError.pipelineModule()] : []),
        ...(measured && window.CoachingOverlay ? [window.CoachingOverlay.pipelineModule()] : []),
        roomModule(),
    ]);
    XR8.run({ canvas });
};
// The engine is fetched as soon as the page opens, so the press on "open the camera" can start it at once: a phone only
// grants the camera and its motion sensors to something that happens right inside a press.
window.THREE = THREE; // the engine's three.js part looks for THREE on the window
const engineReady = (async () => {
    await Promise.all([script(extras).catch(() => null), measured ? script(coaching).catch(() => null) : null]);
    const loaded = new Promise((resolve) => (window.XR8 ? resolve() : window.addEventListener('xrloaded', resolve, { once: true })));
    await script(engine, { 'data-preload-chunks': 'slam', async: '' });
    await loaded;
})();
engineReady.then(() => state('ready'), tell);
// iPhone asks for the motion sensors in a box of its own, and only from inside a press.
const askSensors = async () => {
    const asks = [window.DeviceMotionEvent, window.DeviceOrientationEvent].filter((E) => E && typeof E.requestPermission === 'function').map((E) => E.requestPermission().catch(() => 'denied'));
    const answers = await Promise.all(asks);
    return !answers.includes('denied');
};
// Do the sensors answer at all? Some browsers (not Chrome or Safari) and some sites' settings keep them shut.
const sensorsAlive = () => new Promise((resolve) => {
    let got = false;
    const hear = (e) => { if (e.rotationRate || e.accelerationIncludingGravity || (e.alpha !== null && e.alpha !== undefined)) { got = true; done(); } };
    const done = () => { window.removeEventListener('devicemotion', hear); window.removeEventListener('deviceorientation', hear); resolve(got); };
    window.addEventListener('devicemotion', hear); window.addEventListener('deviceorientation', hear);
    setTimeout(done, 1500);
});
$('lvStart').onclick = async () => {
    $('lvStart').disabled = true;
    $('lvWhy').hidden = true;
    const allowed = await askSensors(); // first thing in the press
    state('loading the camera engine…');
    try {
        if (!allowed) throw new Error(T.sensorsOff);
        await engineReady;
        // Not a reason to stop (the engine decides), but worth knowing when a trial goes wrong.
        sensorsAlive().then((alive) => { if (!alive && !camera) state('no motion events yet'); });
        $('lvIntro').hidden = true;
        if (window.XRExtras) window.XRExtras.Loading.showLoading({ onxrloaded: run }); else run();
    } catch (e) {
        tell(e);
        $('lvWhy').textContent = String(e.message || e); $('lvWhy').hidden = false;
        $('lvIntro').hidden = false;
        $('lvStart').disabled = false;
    }
};
tally();
// For trials: where a piece is on the screen.
const screenOf = (item) => { const v = item.group.position.clone(); v.y += Math.min(0.3, item.box.y / 2); v.project(camera); return [Math.round((v.x + 1) / 2 * window.innerWidth), Math.round((1 - v.y) / 2 * window.innerHeight)]; };
window.OzLive = { items, lines, screenOf, get floorY() { return floorY; } };
