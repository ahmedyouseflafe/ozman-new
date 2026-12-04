// The shop as a room you walk into. Every kind of shop gets its own room: a restaurant's warm dining hall with tables and
// menu boards, a patisserie's pastel glass counters, a boutique's clothes rails and mannequins, a dark tech showroom with
// glowing plinths, a furniture showroom with little living rooms… Drag to look around, tap the floor to walk, tap a
// product to step up to it. Fulla (the robot) can walk you to a product: the page answers her 'ozfulla:open' event.
import * as THREE from 'three';
import { GLTFLoader } from 'three/addons/loaders/GLTFLoader.js';

const data = JSON.parse(document.getElementById('roomData').textContent);
const T = JSON.parse(document.getElementById('roomText').textContent);
const sections = data.sections || [];
const $ = (id) => document.getElementById(id);
const rtl = document.documentElement.dir === 'rtl';
const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
const money = (n) => (n == null ? '' : `${Number(n).toLocaleString('en', { maximumFractionDigits: 2 })} ₪`);
const rand = (() => { let s = 7; return () => ((s = (s * 16807) % 2147483647) / 2147483647); })();

if (!sections.length) { $('roomEmpty').hidden = false; $('roomLoading').hidden = true; }

// ── Painting helpers (every texture is drawn here, nothing to download) ─────
const canvasTexture = (w, h, draw, repeat = null) => {
    const c = document.createElement('canvas');
    c.width = w; c.height = h;
    draw(c.getContext('2d'), w, h);
    const t = new THREE.CanvasTexture(c);
    t.colorSpace = THREE.SRGBColorSpace;
    t.anisotropy = 8;
    if (repeat) { t.wrapS = t.wrapT = THREE.RepeatWrapping; t.repeat.set(repeat[0], repeat[1]); }
    return t;
};
const shade = (hex, f) => { const c = new THREE.Color(hex); c.multiplyScalar(f); return `#${c.getHexString()}`; };
const paint = {
    wood: (base) => (g, w, h) => {
        const rows = 8;
        for (let r = 0; r < rows; r++) {
            g.fillStyle = shade(base, 0.86 + rand() * 0.28); g.fillRect(0, (r * h) / rows, w, h / rows);
            g.strokeStyle = 'rgba(0,0,0,.18)'; g.lineWidth = 2; g.strokeRect(0, (r * h) / rows, w, h / rows);
            const cut = rand() * w; g.beginPath(); g.moveTo(cut, (r * h) / rows); g.lineTo(cut, ((r + 1) * h) / rows); g.stroke();
            g.strokeStyle = 'rgba(0,0,0,.05)';
            for (let i = 0; i < 4; i++) { const y = (r * h) / rows + rand() * (h / rows); g.beginPath(); g.moveTo(0, y); g.bezierCurveTo(w / 3, y + 3, (2 * w) / 3, y - 3, w, y); g.stroke(); }
        }
    },
    tiles: (a, b, line = 'rgba(0,0,0,.12)') => (g, w, h) => {
        g.fillStyle = a; g.fillRect(0, 0, w, h); g.fillStyle = b; g.fillRect(0, 0, w / 2, h / 2); g.fillRect(w / 2, h / 2, w / 2, h / 2);
        g.strokeStyle = line; g.lineWidth = 2; g.strokeRect(0, 0, w, h); g.strokeRect(0, 0, w / 2, h / 2); g.strokeRect(w / 2, h / 2, w / 2, h / 2);
    },
    plain: (a, line = 'rgba(120,110,100,.18)') => (g, w, h) => { g.fillStyle = a; g.fillRect(0, 0, w, h); g.strokeStyle = line; g.lineWidth = 3; g.strokeRect(0, 0, w, h); },
    marble: (a) => (g, w, h) => {
        g.fillStyle = a; g.fillRect(0, 0, w, h);
        g.strokeStyle = 'rgba(160,150,170,.35)'; g.lineWidth = 1.5;
        for (let i = 0; i < 9; i++) { let x = rand() * w, y = 0; g.beginPath(); g.moveTo(x, y); while (y < h) { x += (rand() - 0.5) * 40; y += 20 + rand() * 30; g.lineTo(x, y); } g.stroke(); }
        g.strokeStyle = 'rgba(0,0,0,.06)'; g.lineWidth = 2; g.strokeRect(0, 0, w, h);
    },
    gloss: (a) => (g, w, h) => { g.fillStyle = a; g.fillRect(0, 0, w, h); g.strokeStyle = 'rgba(8,222,244,.25)'; g.lineWidth = 2; g.strokeRect(1, 1, w - 2, h - 2); },
    brick: (base) => (g, w, h) => {
        g.fillStyle = '#d8c7b4'; g.fillRect(0, 0, w, h);
        const bh = h / 8, bw = w / 4;
        for (let r = 0; r < 8; r++) for (let c = -1; c < 5; c++) {
            g.fillStyle = shade(base, 0.82 + rand() * 0.3);
            g.fillRect(c * bw + (r % 2 ? bw / 2 : 0) + 3, r * bh + 3, bw - 6, bh - 6);
        }
    },
    stripes: (a, b, n = 10) => (g, w, h) => { for (let i = 0; i < n; i++) { g.fillStyle = i % 2 ? b : a; g.fillRect((i * w) / n, 0, w / n, h); } },
    dots: (a, colors) => (g, w, h) => { g.fillStyle = a; g.fillRect(0, 0, w, h); for (let i = 0; i < 26; i++) { g.fillStyle = colors[i % colors.length]; g.beginPath(); g.arc(rand() * w, rand() * h, 8 + rand() * 12, 0, 7); g.fill(); } },
    panel: (a, line) => (g, w, h) => {
        g.fillStyle = a; g.fillRect(0, 0, w, h); g.fillStyle = line; g.fillRect(0, h * 0.62, w, 3);
        g.globalAlpha = 0.12; g.fillRect(0, h * 0.62 - 10, w, 23); g.globalAlpha = 1; g.strokeStyle = 'rgba(255,255,255,.05)'; g.strokeRect(0, 0, w, h);
    },
    clean: (a, b) => (g, w, h) => { g.fillStyle = a; g.fillRect(0, 0, w, h); g.fillStyle = b; g.fillRect(0, h * 0.55, w, h * 0.45); g.fillStyle = 'rgba(255,255,255,.6)'; g.fillRect(0, h * 0.55, w, 4); },
};

// ── One look per kind of shop ───────────────────────────────────────────────
// display: how its products are shown (frames, menu boards, clothes rails, glass counters, lit plinths).
// island: what stands in the middle of each bay (dining tables, a cake stand, mannequins, a sofa corner…).
const THEMES = {
    general: { bg: 0xeef2f5, floor: paint.plain('#e7e2da'), floorRep: 1.2, wall: { color: 0xfbfbfc }, ceiling: 0xffffff, light: [0xffffff, 1.35], warm: 0xffffff,
        accent: 0x08def4, display: 'frames', island: null, sign: ['#0b1620', '#08def4'], label: ['#ffffff', '#0b1620', '#0a7fa0'], door: 0x0b1620 },
    restaurant: { bg: 0x2a1d16, fog: [0x2a1d16, 10, 30], floor: paint.wood('#7a4b2a'), floorRep: 2.2, wall: { paint: paint.brick('#a0522d'), rep: 2.6 }, ceiling: 0x3a2a20,
        light: [0xffe1b8, 1.15], warm: 0xffc27a, accent: 0xffb347, display: 'menu', island: 'dining', pendants: true, artGlow: 0.55,
        sign: ['#1e1712', '#ffcf7a'], label: ['#1f2a24', '#f4f1e8', '#ffd27a'], door: 0x3b2416 },
    sweets: { bg: 0xfff4f7, fog: [0xfff4f7, 12, 34], floor: paint.tiles('#fde7ee', '#fffaf2'), floorRep: 1.1, wall: { paint: paint.stripes('#fff6f0', '#ffe3ec', 12), rep: 3 }, ceiling: 0xfffaf6,
        light: [0xfff0f3, 1.35], warm: 0xffe7c2, accent: 0xff7aa8, display: 'vitrine', island: 'cakestand', pendants: true, awning: true,
        sign: ['#ff7aa8', '#ffffff'], label: ['#fff7fa', '#5a2a3a', '#d9416e'], door: 0xff9cbc },
    krembo: { bg: 0xfff3d6, fog: [0xfff3d6, 12, 34], floor: paint.tiles('#ffd6e8', '#c9f0ff'), floorRep: 1.1, wall: { paint: paint.dots('#fff8ea', ['#ff6fa3', '#7ad3ff', '#ffd24d', '#8ee08a']), rep: 3 }, ceiling: 0xfffdf6,
        light: [0xffffff, 1.4], warm: 0xfff1cc, accent: 0xff4f8b, display: 'vitrine', island: 'krembo', pendants: true, awning: true,
        sign: ['#5a2d1a', '#ffd24d'], label: ['#ffffff', '#5a2d1a', '#ff4f8b'], door: 0x5a2d1a },
    clothing: { bg: 0xf3eee8, fog: [0xf3eee8, 11, 32], floor: paint.wood('#9b7653'), floorRep: 2.2, wall: { color: 0xf5efe8 }, ceiling: 0xfbf8f4,
        light: [0xfff6ea, 1.25], warm: 0xffe9c8, accent: 0xc8a165, display: 'rack', island: 'boutique',
        sign: ['#1c1a18', '#e6c891'], label: ['#ffffff', '#1c1a18', '#9a6b2f'], door: 0x1c1a18 },
    cosmetics: { bg: 0xfff6f6, fog: [0xfff6f6, 12, 34], floor: paint.marble('#fbf7f8'), floorRep: 1.6, wall: { paint: paint.clean('#fff8f8', '#f6e3e4'), rep: 4 }, ceiling: 0xffffff,
        light: [0xfff3f3, 1.4], warm: 0xffe4e1, accent: 0xd8a39d, display: 'plinth', island: 'vanity',
        sign: ['#f3d9d6', '#7a3e44'], label: ['#ffffff', '#5b3036', '#c26a73'], door: 0xd8a39d },
    electronics: { bg: 0x070b12, fog: [0x070b12, 9, 28], floor: paint.gloss('#0d131c'), floorRep: 1.6, wall: { paint: paint.panel('#0b111a', '#08def4'), rep: 3 }, ceiling: 0x05080d,
        light: [0xbfe9ff, 1.0], warm: 0x9fe6ff, accent: 0x08def4, display: 'plinth', island: 'techtable', glossy: true, artGlow: 0.85,
        sign: ['#03121a', '#08def4'], label: ['#0b131c', '#e8f6fb', '#08def4'], door: 0x03121a },
    furniture_appliances: { bg: 0xf1ede6, fog: [0xf1ede6, 11, 32], floor: paint.wood('#b88b5a'), floorRep: 2.4, wall: { color: 0xf3efe8 }, ceiling: 0xfdfbf7,
        light: [0xfff4e4, 1.3], warm: 0xffe3b8, accent: 0x8c6a4a, display: 'frames', island: 'livingroom',
        sign: ['#3e2f23', '#f2dcc0'], label: ['#ffffff', '#3e2f23', '#8c5a2e'], door: 0x3e2f23 },
    dental: { bg: 0xf2fbfa, fog: [0xf2fbfa, 12, 34], floor: paint.plain('#eef6f5', 'rgba(60,140,130,.12)'), floorRep: 1.2, wall: { paint: paint.clean('#ffffff', '#e2f4f1'), rep: 4 }, ceiling: 0xffffff,
        light: [0xf5ffff, 1.4], warm: 0xffffff, accent: 0x2bb5a5, display: 'plinth', island: 'plants',
        sign: ['#e2f4f1', '#16766b'], label: ['#ffffff', '#16443e', '#1b9c8e'], door: 0x16766b },
};
const theme = THEMES[data.shop?.type] || THEMES.general;
const accent = new THREE.Color(theme.accent);

// ── The hall ────────────────────────────────────────────────────────────────
const W = 8, H = 3.5, BAY = 9.5, EYE = 1.62, PER_WALL = 5, GAP = 1.6;
const length = Math.max(1, sections.length) * BAY;
const canvas = $('room');
const renderer = new THREE.WebGLRenderer({ canvas, antialias: true, powerPreference: 'high-performance' });
renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 2));
renderer.outputColorSpace = THREE.SRGBColorSpace;
renderer.toneMapping = THREE.ACESFilmicToneMapping;
renderer.toneMappingExposure = 1.05;
const scene = new THREE.Scene();
scene.background = new THREE.Color(theme.bg);
const [fogColor, fogNear, fogFar] = theme.fog || [theme.bg, 12, 34];
scene.fog = new THREE.Fog(fogColor, fogNear, fogFar);
const camera = new THREE.PerspectiveCamera(62, 1, 0.05, 80);
camera.rotation.order = 'YXZ';
document.body.style.background = `#${new THREE.Color(theme.bg).getHexString()}`;
document.body.dataset.theme = data.shop?.type || 'general';

scene.add(new THREE.HemisphereLight(theme.light[0], 0x8a8f96, theme.light[1]));
scene.add(new THREE.AmbientLight(theme.warm, 0.45));
const sun = new THREE.DirectionalLight(theme.warm, 0.7);
sun.position.set(2, 6, 4);
scene.add(sun);

const mat = (color, extra = {}) => new THREE.MeshStandardMaterial({ color, roughness: 0.6, ...extra });
const glow = (color) => new THREE.MeshBasicMaterial({ color });
const add = (mesh, x, y, z, parent = scene) => { mesh.position.set(x, y, z); parent.add(mesh); return mesh; };

const floorTex = canvasTexture(512, 512, theme.floor, [W / theme.floorRep, (length + 14) / theme.floorRep]);
const floor = new THREE.Mesh(new THREE.PlaneGeometry(W, length + 14),
    mat(0xffffff, { map: floorTex, roughness: theme.glossy ? 0.18 : 0.6, metalness: theme.glossy ? 0.5 : 0.05 }));
floor.rotation.x = -Math.PI / 2;
floor.position.set(0, 0, -length / 2 + 4);
floor.userData.floor = true;
scene.add(floor);

const wallMat = theme.wall.paint
    ? mat(0xffffff, { map: canvasTexture(512, 512, theme.wall.paint, [(length + 1) / theme.wall.rep, (H / theme.wall.rep) * 1.4]), roughness: 0.9 })
    : mat(theme.wall.color, { roughness: 0.9, emissive: 0x1c1e22 });
const wall = (w, h, x, y, z, ry) => { const m = new THREE.Mesh(new THREE.PlaneGeometry(w, h), wallMat); m.rotation.y = ry; return add(m, x, y, z); };
wall(length + 1, H, -W / 2, H / 2, -length / 2 + 0.5, Math.PI / 2);
wall(length + 1, H, W / 2, H / 2, -length / 2 + 0.5, -Math.PI / 2);
add(new THREE.Mesh(new THREE.PlaneGeometry(W, H), wallMat), 0, H / 2, -length);
const ceiling = new THREE.Mesh(new THREE.PlaneGeometry(W, length + 1), mat(theme.ceiling, { roughness: 1 }));
ceiling.rotation.x = Math.PI / 2; add(ceiling, 0, H, -length / 2 + 0.5);
for (const x of [-W / 2 + 0.01, W / 2 - 0.01]) add(new THREE.Mesh(new THREE.BoxGeometry(0.02, 0.05, length), glow(accent)), x, 0.12, -length / 2);
if (theme.glossy) for (const x of [-W / 2 + 0.02, W / 2 - 0.02]) add(new THREE.Mesh(new THREE.BoxGeometry(0.02, 0.03, length), glow(accent)), x, H - 0.25, -length / 2);
// Lights: pendants over warm rooms, light lines elsewhere.
const bulbMat = glow(theme.warm);
for (let z = -1; z > -length; z -= 3) {
    if (theme.pendants) {
        for (const x of [-1.9, 1.9]) {
            add(new THREE.Mesh(new THREE.CylinderGeometry(0.006, 0.006, 0.8), mat(0x222222)), x, H - 0.4, z);
            add(new THREE.Mesh(new THREE.ConeGeometry(0.22, 0.24, 24, 1, true), mat(theme.island === 'dining' ? 0x1e1712 : theme.accent, { side: THREE.DoubleSide })), x, H - 0.85, z);
            add(new THREE.Mesh(new THREE.SphereGeometry(0.07, 16, 12), bulbMat), x, H - 0.95, z);
        }
    } else {
        const strip = new THREE.Mesh(new THREE.PlaneGeometry(theme.glossy ? 0.05 : 0.14, 2.2), theme.glossy ? glow(accent) : bulbMat);
        strip.rotation.x = Math.PI / 2; add(strip, 0, H - 0.01, z);
    }
}

// The doorway with the shop's name above it.
const sign = (text, w, h, [bg, fg] = theme.sign) => canvasTexture(w, h, (g, cw, ch) => {
    g.fillStyle = bg; g.fillRect(0, 0, cw, ch);
    g.fillStyle = fg; g.textAlign = 'center'; g.textBaseline = 'middle'; g.direction = rtl ? 'rtl' : 'ltr';
    let size = ch * 0.5;
    g.font = `900 ${size}px Cairo, sans-serif`;
    while (g.measureText(text).width > cw * 0.9 && size > 12) { size -= 2; g.font = `900 ${size}px Cairo, sans-serif`; }
    g.fillText(text, cw / 2, ch / 2 + 2);
});
const doorMat = mat(theme.door, { roughness: 0.4, metalness: 0.3 });
for (const x of [-W / 2 + 0.4, W / 2 - 0.4]) add(new THREE.Mesh(new THREE.BoxGeometry(0.28, H, 0.28), doorMat), x, H / 2, 0.2);
add(new THREE.Mesh(new THREE.BoxGeometry(W, 0.66, 0.28), [doorMat, doorMat, doorMat, doorMat, new THREE.MeshBasicMaterial({ map: sign(data.shop?.name || '', 1500, 124) }), doorMat]), 0, H - 0.33, 0.2);
if (theme.awning) {
    const awning = add(new THREE.Mesh(new THREE.BoxGeometry(W - 0.6, 0.05, 1.1), mat(0xffffff, { map: canvasTexture(256, 64, paint.stripes('#ffffff', `#${accent.getHexString()}`, 10)) })), 0, H - 0.78, 0.8);
    awning.rotation.x = -0.35;
}

// ── Products ────────────────────────────────────────────────────────────────
const pickables = [];
const spots = new Map();
const sectionStarts = [];
const islands = [];               // {z, r}: the middle of a bay, walked around
const textures = [];
const placeholder = (name) => canvasTexture(512, 512, (g, w, h) => {
    g.fillStyle = '#ffffff'; g.fillRect(0, 0, w, h);
    g.fillStyle = `#${accent.getHexString()}`; g.globalAlpha = 0.18; g.fillRect(0, 0, w, h); g.globalAlpha = 1;
    g.fillStyle = shade(theme.accent, 0.7); g.font = '900 220px Cairo, sans-serif'; g.textAlign = 'center'; g.textBaseline = 'middle';
    g.fillText((name || T.placeholder).trim().charAt(0), w / 2, h / 2 + 10);
});
// Photos are cropped square (like the cards on the site), so every product shows the same size.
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
const label = (p, [bg, fg, price] = theme.label) => canvasTexture(640, 220, (g, w, h) => {
    g.fillStyle = bg; g.fillRect(0, 0, w, h);
    g.fillStyle = `#${accent.getHexString()}`; g.fillRect(0, h - 8, w, 8);
    g.direction = rtl ? 'rtl' : 'ltr'; g.textAlign = 'center'; g.textBaseline = 'middle';
    let name = p.name || '';
    g.font = '800 46px Cairo, sans-serif';
    while (g.measureText(name).width > w * 0.92 && name.length > 4) name = name.slice(0, -2);
    if (name !== p.name) name = name.trim() + '…';
    g.fillStyle = fg; g.fillText(name, w / 2, 68);
    const sale = p.discount_price && p.final_price < p.price;
    g.font = '900 64px Cairo, sans-serif'; g.fillStyle = sale ? '#e2304a' : price;
    g.fillText(money(p.final_price), w / 2 + (sale ? 70 : 0) * (rtl ? 1 : -1), 150);
    if (sale) {
        g.font = '700 40px Cairo, sans-serif'; g.fillStyle = '#8a97a3';
        const x = w / 2 - 150 * (rtl ? 1 : -1);
        g.fillText(money(p.price), x, 152);
        const tw = g.measureText(money(p.price)).width;
        g.strokeStyle = '#8a97a3'; g.lineWidth = 4; g.beginPath(); g.moveTo(x - tw / 2, 152); g.lineTo(x + tw / 2, 152); g.stroke();
    }
});
const artPlane = (p, w, h) => {
    // The photo lights itself a little, so it reads well in warm, dark or pastel rooms alike.
    const art = new THREE.Mesh(new THREE.PlaneGeometry(w, h), mat(0xffffff, { roughness: 0.5, emissive: 0xffffff, emissiveIntensity: 0 }));
    art.userData.glow = theme.artGlow ?? 0.35;
    textures.push(photo(p.image, p.name).then((tex) => {
        art.material.map = tex; art.material.emissiveMap = tex; art.material.emissiveIntensity = art.userData.glow; art.material.needsUpdate = true;
    }));
    return art;
};
const tagPlane = (p, w, h) => new THREE.Mesh(new THREE.PlaneGeometry(w, h), new THREE.MeshBasicMaterial({ map: label(p) }));
const dark = mat(0x111418, { roughness: 0.35, metalness: 0.4 });
const white = mat(0xffffff, { roughness: 0.6 });
const glass = new THREE.MeshPhysicalMaterial({ color: 0xffffff, roughness: 0.05, transparent: true, opacity: 0.22, metalness: 0 });

// Each display builds one product inside a group whose +z faces the hall; it returns what can be tapped and how far from
// the wall the customer stands to look at it.
const DISPLAYS = {
    frames(g, p) {
        add(new THREE.Mesh(new THREE.BoxGeometry(1.2, 1.2, 0.06), [dark, dark, dark, dark, white, dark]), 0, 1.62, 0.03, g);
        const art = add(artPlane(p, 1.05, 1.05), 0, 1.62, 0.065, g);
        const tag = add(tagPlane(p, 1.05, 0.36), 0, 0.82, 0.05, g);
        add(new THREE.Mesh(new THREE.BoxGeometry(1.25, 0.04, 0.22), dark), 0, 0.6, 0.11, g);
        add(new THREE.Mesh(new THREE.BoxGeometry(0.7, 0.03, 0.12), bulbMat), 0, 2.35, 0.1, g);
        return { picks: [art, tag], art, stand: 2.1, pitch: -0.04 };
    },
    menu(g, p) {      // a framed dish with a chalkboard price under it and a little brass lamp
        const wood = mat(0x4a2c18, { roughness: 0.5 });
        const brass = mat(0xc79a4a, { metalness: 0.8, roughness: 0.3, side: THREE.DoubleSide });
        add(new THREE.Mesh(new THREE.BoxGeometry(1.2, 1.5, 0.07), wood), 0, 1.55, 0.035, g);
        const art = add(artPlane(p, 1.02, 0.95), 0, 1.84, 0.075, g);
        const tag = add(tagPlane(p, 1.02, 0.36), 0, 1.13, 0.075, g);
        add(new THREE.Mesh(new THREE.CylinderGeometry(0.012, 0.012, 0.32), brass), 0, 2.45, 0.16, g).rotation.x = Math.PI / 2;
        add(new THREE.Mesh(new THREE.ConeGeometry(0.1, 0.12, 20, 1, true), brass), 0, 2.42, 0.32, g);
        add(new THREE.Mesh(new THREE.SphereGeometry(0.04, 12, 8), bulbMat), 0, 2.38, 0.32, g);
        return { picks: [art, tag], art, stand: 2.2, pitch: 0.02 };
    },
    rack(g, p) {      // hangs on a clothes rail, with a tag
        const brass = mat(0xc8a165, { metalness: 0.85, roughness: 0.3 });
        add(new THREE.Mesh(new THREE.CylinderGeometry(0.018, 0.018, GAP), brass), 0, 2.05, 0.42, g).rotation.z = Math.PI / 2;
        add(new THREE.Mesh(new THREE.BoxGeometry(0.04, 0.04, 0.42), brass), -GAP / 2 + 0.04, 2.05, 0.21, g);
        add(new THREE.Mesh(new THREE.TorusGeometry(0.05, 0.008, 6, 20, Math.PI * 1.3), brass), 0, 2.02, 0.42, g).rotation.y = Math.PI / 2;
        add(new THREE.Mesh(new THREE.BoxGeometry(0.62, 0.025, 0.025), mat(0x2b2118)), 0, 1.93, 0.42, g);
        const art = add(artPlane(p, 0.86, 1.05), 0, 1.38, 0.43, g);
        const tag = add(tagPlane(p, 0.62, 0.22), 0.25, 0.78, 0.45, g);
        tag.rotation.z = rtl ? 0.06 : -0.06;
        return { picks: [art, tag], art, stand: 2.2, pitch: -0.1 };
    },
    vitrine(g, p) {   // on a glass counter, standing on a plate
        const front = mat(theme.accent, { roughness: 0.5 });
        add(new THREE.Mesh(new THREE.BoxGeometry(GAP - 0.08, 0.9, 0.72), [white, white, white, white, front, white]), 0, 0.45, 0.36, g);
        add(new THREE.Mesh(new THREE.BoxGeometry(GAP - 0.08, 0.36, 0.7), glass), 0, 1.08, 0.36, g);
        add(new THREE.Mesh(new THREE.BoxGeometry(GAP - 0.1, 0.015, 0.68), bulbMat), 0, 1.255, 0.36, g);
        add(new THREE.Mesh(new THREE.CylinderGeometry(0.3, 0.26, 0.03, 32), white), 0, 1.28, 0.36, g);
        add(new THREE.Mesh(new THREE.BoxGeometry(0.78, 0.78, 0.02), white), 0, 1.68, 0.29, g).rotation.x = -0.12;
        const art = add(artPlane(p, 0.74, 0.74), 0, 1.68, 0.302, g);
        art.rotation.x = -0.12;
        const tag = add(tagPlane(p, 0.95, 0.33), 0, 0.55, 0.725, g);
        return { picks: [art, tag], art, stand: 2.25, pitch: -0.3 };
    },
    plinth(g, p) {    // on a lit plinth, its label on the plinth's face
        const body = mat(theme.glossy ? 0x0e1520 : 0xffffff, { roughness: theme.glossy ? 0.25 : 0.5, metalness: theme.glossy ? 0.5 : 0 });
        add(new THREE.Mesh(new THREE.BoxGeometry(0.85, 1.05, 0.7), body), 0, 0.525, 0.6, g);
        add(new THREE.LineSegments(new THREE.EdgesGeometry(new THREE.BoxGeometry(0.86, 1.05, 0.7)), new THREE.LineBasicMaterial({ color: accent })), 0, 0.525, 0.6, g);
        add(new THREE.Mesh(new THREE.BoxGeometry(0.82, 0.82, 0.03), body), 0, 1.55, 0.6, g).rotation.x = -0.08;
        const art = add(artPlane(p, 0.78, 0.78), 0, 1.55, 0.62, g);
        art.rotation.x = -0.08;
        const tag = add(tagPlane(p, 0.8, 0.28), 0, 0.72, 0.955, g);
        add(new THREE.Mesh(new THREE.PlaneGeometry(0.9, 2.2), mat(theme.glossy ? 0x101a26 : 0xffffff, { emissive: theme.glossy ? accent.clone().multiplyScalar(0.15) : new THREE.Color(0) })), 0, 1.45, 0.02, g);
        return { picks: [art, tag], art, stand: 2.25, pitch: -0.24 };
    },
};

// The middle of each bay. Each returns how wide it is, so walks go around it.
const ISLANDS = {
    dining(z) {
        const wood = mat(0x6b3f22, { roughness: 0.5 });
        add(new THREE.Mesh(new THREE.CylinderGeometry(0.62, 0.62, 0.05, 36), wood), 0, 0.76, z);
        add(new THREE.Mesh(new THREE.CylinderGeometry(0.64, 0.66, 0.02, 36), mat(0xf4efe6)), 0, 0.79, z);
        add(new THREE.Mesh(new THREE.CylinderGeometry(0.05, 0.08, 0.74), dark), 0, 0.37, z);
        for (let i = 0; i < 4; i++) {
            const a = (i * Math.PI) / 2 + Math.PI / 4;
            const chair = new THREE.Group();
            chair.position.set(Math.cos(a) * 0.9, 0, z + Math.sin(a) * 0.9);
            chair.lookAt(0, 0, z);
            scene.add(chair);
            add(new THREE.Mesh(new THREE.BoxGeometry(0.42, 0.05, 0.42), wood), 0, 0.46, 0, chair);
            add(new THREE.Mesh(new THREE.BoxGeometry(0.42, 0.5, 0.05), wood), 0, 0.72, -0.19, chair);
            for (const [lx, lz] of [[-0.18, -0.18], [0.18, -0.18], [-0.18, 0.18], [0.18, 0.18]]) add(new THREE.Mesh(new THREE.CylinderGeometry(0.02, 0.02, 0.46), dark), lx, 0.23, lz, chair);
        }
        add(new THREE.Mesh(new THREE.CylinderGeometry(0.03, 0.03, 0.14, 12), mat(0xf6f0dc)), 0, 0.87, z);
        add(new THREE.Mesh(new THREE.SphereGeometry(0.025, 8, 6), glow(0xffb347)), 0, 0.96, z);
        return 1.25;
    },
    cakestand(z) {
        const cream = mat(0xfff3e0);
        add(new THREE.Mesh(new THREE.CylinderGeometry(0.5, 0.55, 0.85, 36), white), 0, 0.425, z);
        add(new THREE.Mesh(new THREE.CylinderGeometry(0.4, 0.4, 0.22, 36), cream), 0, 0.96, z);
        add(new THREE.Mesh(new THREE.CylinderGeometry(0.3, 0.3, 0.2, 36), mat(theme.accent)), 0, 1.17, z);
        add(new THREE.Mesh(new THREE.CylinderGeometry(0.2, 0.2, 0.18, 36), cream), 0, 1.36, z);
        add(new THREE.Mesh(new THREE.SphereGeometry(0.06, 16, 12), mat(0xd92b4b)), 0, 1.5, z);
        add(new THREE.Mesh(new THREE.TorusGeometry(0.5, 0.012, 8, 48), glow(accent)), 0, 0.85, z).rotation.x = Math.PI / 2;
        return 0.8;
    },
    krembo(z) {       // a giant krembo: biscuit, marshmallow dome, chocolate
        add(new THREE.Mesh(new THREE.CylinderGeometry(0.55, 0.6, 0.6, 36), white), 0, 0.3, z);
        add(new THREE.Mesh(new THREE.CylinderGeometry(0.46, 0.46, 0.08, 36), mat(0xd9a45b)), 0, 0.64, z);
        add(new THREE.Mesh(new THREE.SphereGeometry(0.44, 40, 24, 0, Math.PI * 2, 0, Math.PI / 2), mat(0x3a1d10, { roughness: 0.25, metalness: 0.1 })), 0, 0.68, z).scale.y = 1.35;
        add(new THREE.Mesh(new THREE.TorusGeometry(0.47, 0.02, 8, 48), mat(0xff4f8b)), 0, 0.68, z).rotation.x = Math.PI / 2;
        return 0.8;
    },
    boutique(z) {     // a table of folded clothes between two mannequins
        const wood = mat(0x8a6a48, { roughness: 0.5 });
        add(new THREE.Mesh(new THREE.BoxGeometry(1.2, 0.08, 0.7), wood), 0, 0.82, z);
        for (const [lx, lz] of [[-0.55, -0.3], [0.55, -0.3], [-0.55, 0.3], [0.55, 0.3]]) add(new THREE.Mesh(new THREE.BoxGeometry(0.05, 0.8, 0.05), dark), lx, 0.4, z + lz);
        const colors = [0xd9cbb8, 0x30415d, 0xa9443b, 0xe8e2d8, 0x4b5b3d];
        for (let i = 0; i < 5; i++) add(new THREE.Mesh(new THREE.BoxGeometry(0.32, 0.05, 0.26), mat(colors[i])), -0.4 + (i % 3) * 0.4, 0.89 + Math.floor(i / 3) * 0.055, z + (i < 3 ? -0.12 : 0.14));
        const skin = mat(0xefe7dd, { roughness: 0.4 });
        for (const side of [-1, 1]) {
            const mx = side * 0.95, mz = z - 0.1;
            add(new THREE.Mesh(new THREE.CylinderGeometry(0.2, 0.22, 0.03, 24), dark), mx, 0.015, mz);
            add(new THREE.Mesh(new THREE.CylinderGeometry(0.015, 0.015, 0.75), dark), mx, 0.4, mz);
            add(new THREE.Mesh(new THREE.CapsuleGeometry(0.17, 0.55, 6, 16), skin), mx, 1.15, mz);
            add(new THREE.Mesh(new THREE.SphereGeometry(0.1, 16, 12), skin), mx, 1.62, mz);
            add(new THREE.Mesh(new THREE.CylinderGeometry(0.19, 0.24, 0.5, 20, 1, true), mat(side < 0 ? 0xa9443b : 0x30415d, { side: THREE.DoubleSide })), mx, 1.12, mz);
        }
        return 1.25;
    },
    vanity(z) {       // a round island with two mirrors and little bottles
        const rose = mat(0xd8a39d, { metalness: 0.7, roughness: 0.25 });
        add(new THREE.Mesh(new THREE.CylinderGeometry(0.6, 0.6, 0.9, 40), white), 0, 0.45, z);
        add(new THREE.Mesh(new THREE.TorusGeometry(0.6, 0.015, 8, 48), rose), 0, 0.9, z).rotation.x = Math.PI / 2;
        for (const side of [-1, 1]) {
            add(new THREE.Mesh(new THREE.TorusGeometry(0.24, 0.02, 10, 40), rose), side * 0.25, 1.32, z).rotation.y = Math.PI / 2;
            add(new THREE.Mesh(new THREE.CircleGeometry(0.23, 32), mat(0xdfe8ee, { metalness: 0.9, roughness: 0.05 })), side * 0.25, 1.32, z).rotation.y = (Math.PI / 2) * side;
        }
        const tints = [0xf2b8c6, 0xffffff, 0xe3c5a8, 0xc9a0dc, 0xf6d6a8];
        for (let i = 0; i < 7; i++) { const a = (i / 7) * Math.PI * 2; add(new THREE.Mesh(new THREE.CylinderGeometry(0.035, 0.04, 0.14 + (i % 3) * 0.04, 12), mat(tints[i % 5], { roughness: 0.2 })), Math.cos(a) * 0.45, 0.98, z + Math.sin(a) * 0.45); }
        return 0.9;
    },
    techtable(z) {    // a demo table with a big glowing screen
        add(new THREE.Mesh(new THREE.BoxGeometry(1.3, 0.85, 0.7), mat(0x0e1520, { roughness: 0.2, metalness: 0.6 })), 0, 0.425, z);
        add(new THREE.Mesh(new THREE.BoxGeometry(1.32, 0.02, 0.72), glow(accent)), 0, 0.86, z);
        const screen = add(new THREE.Mesh(new THREE.BoxGeometry(1.1, 0.64, 0.04), mat(0x05080d)), 0, 1.3, z);
        const face = new THREE.MeshBasicMaterial({ map: sign(data.shop?.name || '', 640, 360, ['#03121a', '#08def4']) });
        for (const [dz, ry] of [[0.021, 0], [-0.021, Math.PI]]) { const s = new THREE.Mesh(new THREE.PlaneGeometry(1.04, 0.58), face); s.position.z = dz; s.rotation.y = ry; screen.add(s); }
        add(new THREE.Mesh(new THREE.CylinderGeometry(0.03, 0.05, 0.2), dark), 0, 0.96, z);
        return 0.9;
    },
    livingroom(z) {   // a rug, a sofa, a coffee table and a floor lamp
        add(new THREE.Mesh(new THREE.PlaneGeometry(2.0, 1.5), mat(0xffffff, { map: canvasTexture(256, 192, paint.stripes('#d9c7ad', '#c4ab8a', 8)) })), 0, 0.005, z).rotation.x = -Math.PI / 2;
        const fabric = mat(0x6d7f8c, { roughness: 0.9 });
        const sofa = new THREE.Group(); sofa.position.set(0, 0, z - 0.45); scene.add(sofa);
        add(new THREE.Mesh(new THREE.BoxGeometry(1.6, 0.42, 0.75), fabric), 0, 0.21, 0, sofa);
        add(new THREE.Mesh(new THREE.BoxGeometry(1.6, 0.45, 0.18), fabric), 0, 0.62, -0.3, sofa);
        for (const s of [-1, 1]) add(new THREE.Mesh(new THREE.BoxGeometry(0.16, 0.6, 0.75), fabric), s * 0.8, 0.3, 0, sofa);
        add(new THREE.Mesh(new THREE.BoxGeometry(0.34, 0.34, 0.1), mat(0xe8c07a)), -0.45, 0.6, -0.1, sofa).rotation.z = 0.2;
        add(new THREE.Mesh(new THREE.CylinderGeometry(0.32, 0.32, 0.04, 32), mat(0x6b4a2e, { roughness: 0.4 })), 0, 0.42, z + 0.35);
        add(new THREE.Mesh(new THREE.CylinderGeometry(0.04, 0.06, 0.4), dark), 0, 0.2, z + 0.35);
        add(new THREE.Mesh(new THREE.CylinderGeometry(0.012, 0.012, 1.5), dark), 0.95, 0.75, z - 0.6);
        add(new THREE.Mesh(new THREE.CylinderGeometry(0.14, 0.2, 0.25, 24, 1, true), mat(0xf6ead6, { side: THREE.DoubleSide, emissive: 0x332811 })), 0.95, 1.55, z - 0.6);
        return 1.2;
    },
    plants(z) {       // a white bench with plants
        add(new THREE.Mesh(new THREE.BoxGeometry(1.4, 0.45, 0.5), white), 0, 0.225, z);
        const leaves = mat(0x3fa46a, { roughness: 0.8 });
        for (const x of [-0.5, 0.5]) {
            add(new THREE.Mesh(new THREE.CylinderGeometry(0.16, 0.12, 0.3, 20), mat(0xe2f4f1)), x, 0.6, z);
            for (let i = 0; i < 5; i++) add(new THREE.Mesh(new THREE.SphereGeometry(0.16, 10, 8), leaves), x + (rand() - 0.5) * 0.2, 0.85 + rand() * 0.3, z + (rand() - 0.5) * 0.2);
        }
        return 0.9;
    },
};

// A small "3D" badge on the corner of a product that has a 3D model (it can be placed at home through the camera).
const badgeTex = canvasTexture(256, 128, (g, w, h) => {
    g.fillStyle = `#${accent.getHexString()}`;
    g.beginPath(); g.roundRect(4, 4, w - 8, h - 8, 40); g.fill();
    g.fillStyle = '#02161a'; g.font = '900 72px Cairo, sans-serif'; g.textAlign = 'center'; g.textBaseline = 'middle'; g.fillText('3D', w / 2, h / 2 + 4);
});
function badge3d(art) {
    const { width, height } = art.geometry.parameters;
    const b = new THREE.Mesh(new THREE.PlaneGeometry(0.34, 0.17), new THREE.MeshBasicMaterial({ map: badgeTex, transparent: true }));
    b.position.set(art.position.x + (width / 2 - 0.2) * (rtl ? -1 : 1), art.position.y + height / 2 - 0.12, art.position.z + 0.01);
    b.rotation.copy(art.rotation);
    art.parent.add(b);
    b.userData.badge = true;
    badges.push(b);
}
const badges = [];

const gltf = new GLTFLoader();
const turning = [];
const display = DISPLAYS[theme.display] || DISPLAYS.frames;

sections.forEach((section, si) => {
    const z0 = -si * BAY;
    sectionStarts.push(z0);
    const board = add(new THREE.Mesh(new THREE.PlaneGeometry(3.2, 0.55), new THREE.MeshBasicMaterial({ map: sign(section.name, 900, 150), side: THREE.DoubleSide })), 0, H - 0.55, z0 - 0.6);
    for (const x of [-1.2, 1.2]) add(new THREE.Mesh(new THREE.CylinderGeometry(0.006, 0.006, 0.3), dark), x, H - 0.13, z0 - 0.6);
    board.userData.section = si;

    const mid = z0 - BAY / 2 - 0.3;
    const model = section.products.find((p) => p.model);
    if (model) {
        // A product with a 3D model takes the middle of the bay, turning on a pedestal.
        add(new THREE.Mesh(new THREE.CylinderGeometry(0.45, 0.5, 0.8, 40), white), 0, 0.4, mid);
        add(new THREE.Mesh(new THREE.TorusGeometry(0.47, 0.012, 8, 64), glow(accent)), 0, 0.8, mid).rotation.x = Math.PI / 2;
        islands.push({ z: mid, r: 0.9 });
        gltf.load(model.model, (loaded) => {
            const obj = loaded.scene;
            const box = new THREE.Box3().setFromObject(obj);
            const size = box.getSize(new THREE.Vector3());
            const scale = 0.9 / Math.max(size.x, size.y, size.z, 0.001);
            obj.scale.setScalar(scale);
            const c = box.getCenter(new THREE.Vector3()).multiplyScalar(scale);
            obj.position.set(-c.x, 0.8 - box.min.y * scale, -c.z);
            const holder = new THREE.Group(); holder.position.set(0, 0, mid); holder.add(obj); scene.add(holder);
            obj.traverse((m) => { if (m.isMesh) { m.userData.product = model.id; pickables.push(m); } });
            turning.push(holder);
        }, undefined, () => {});
    } else if (ISLANDS[theme.island]) {
        islands.push({ z: mid, r: ISLANDS[theme.island](mid) });
    }

    section.products.forEach((p, i) => {
        const left = i % 2 === 0;
        const k = Math.floor(i / 2);
        if (k >= PER_WALL) return;
        const z = z0 - 1.7 - k * GAP;
        const group = new THREE.Group();
        group.position.set(left ? -W / 2 + 0.04 : W / 2 - 0.04, 0, z);
        group.rotation.y = left ? Math.PI / 2 : -Math.PI / 2;
        scene.add(group);
        const built = display(group, p);
        if (p.model) badge3d(built.art);
        for (const m of built.picks) { m.userData.product = p.id; pickables.push(m); }
        spots.set(p.id, { p, section: section.name, stand: new THREE.Vector3(left ? -W / 2 + built.stand : W / 2 - built.stand, 0, z), yaw: left ? Math.PI / 2 : -Math.PI / 2, pitch: built.pitch ?? -0.04, art: built.art });
    });
});

// ── Moving around ───────────────────────────────────────────────────────────
const me = { x: 0, z: 7, yaw: 0, pitch: -0.04, bob: 0 };
const route = [];                 // legs still to walk
let walk = null;
const LANE = 1.9;                 // the side path around the middle of the bays
const clampX = (x) => Math.max(-W / 2 + 0.8, Math.min(W / 2 - 0.8, x));
const clampZ = (z) => Math.max(-length + 0.8, Math.min(7, z));
const angle = (a) => Math.atan2(Math.sin(a), Math.cos(a));
const curves = {
    whole: (t) => (t < 0.5 ? 4 * t * t * t : 1 - Math.pow(-2 * t + 2, 3) / 2),
    start: (t) => t * t,
    middle: (t) => t,
    end: (t) => 1 - (1 - t) * (1 - t),
};

// A spot inside the middle of a bay moves out to its edge.
function free(x, z) {
    for (const is of islands) {
        const d = Math.hypot(x, z - is.z);
        if (d < is.r + 0.35) {
            if (d < 0.01) return [LANE, z];
            const k = (is.r + 0.35) / d;
            return [x * k, is.z + (z - is.z) * k];
        }
    }
    return [x, z];
}
function walkTo(x, z, yaw = null, onDone = null, speed = 2.6, pitch = -0.04) {
    [x, z] = free(clampX(x), clampZ(z));
    const legs = [];
    const lane = (x >= 0 ? 1 : -1) * LANE;
    let px = me.x, pz = me.z;
    const dir = z < pz ? -1 : 1;
    const ahead = islands.filter((is) => Math.min(pz, z) - is.r < is.z && is.z < Math.max(pz, z) + is.r)
        .sort((a, b) => Math.abs(a.z - pz) - Math.abs(b.z - pz));
    for (const is of ahead) {
        const t = Math.max(0, Math.min(1, (is.z - pz) / ((z - pz) || 1e-6)));
        const xAt = px + (x - px) * t;
        if (Math.abs(xAt) < is.r + 0.3) {
            legs.push({ x: lane, z: is.z - dir * (is.r + 0.45) }, { x: lane, z: is.z + dir * (is.r + 0.45) });
            px = lane; pz = is.z + dir * (is.r + 0.45);
        }
    }
    legs.push({ x, z, yaw, onDone, pitch });
    route.length = 0;
    legs.forEach((leg, i) => route.push({ ...leg, curve: legs.length === 1 ? 'whole' : i === 0 ? 'start' : i === legs.length - 1 ? 'end' : 'middle' }));
    walk = null;
    nextLeg(speed);
}
function nextLeg(speed) {
    const leg = route.shift();
    if (!leg) return;
    const last = route.length === 0;
    const dist = Math.hypot(leg.x - me.x, leg.z - me.z);
    const heading = dist > 0.3 ? Math.atan2(-(leg.x - me.x), -(leg.z - me.z)) : me.yaw;
    const toYaw = last ? (leg.yaw ?? heading) : heading;
    const turn = Math.abs(angle(toYaw - me.yaw));
    const ms = reduced ? 1 : Math.max(last ? 450 : 150, (dist / speed) * 1000 * (leg.curve === 'whole' ? 1.25 : 1), turn * 380);
    walk = { from: { ...me }, to: { x: leg.x, z: leg.z, yaw: toYaw, pitch: last ? leg.pitch ?? -0.04 : -0.04 }, start: performance.now(), ms, done: leg.onDone, speed, curve: curves[leg.curve] };
    canvas.classList.add('walking');
}
function step(now) {
    if (!walk) return;
    const t = Math.min(1, (now - walk.start) / walk.ms);
    const e = walk.curve(t);
    me.x = walk.from.x + (walk.to.x - walk.from.x) * e;
    me.z = walk.from.z + (walk.to.z - walk.from.z) * e;
    me.yaw = walk.from.yaw + angle(walk.to.yaw - walk.from.yaw) * e;
    me.pitch = walk.from.pitch + (walk.to.pitch - walk.from.pitch) * e;
    me.bob = reduced ? 0 : Math.sin(((now - walk.start) / 1000) * Math.PI * 3.4) * 0.022;
    if (t >= 1) {
        const { done, speed } = walk;
        walk = null;
        if (route.length) { nextLeg(speed); return; }
        me.bob = 0;
        canvas.classList.remove('walking');
        done?.();
    }
}
const stop = () => { walk = null; route.length = 0; me.bob = 0; canvas.classList.remove('walking'); };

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
    stop();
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
    if (hit.object.userData.floor) { closeCard(); walkTo(hit.point.x, hit.point.z); }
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
    // Scroll only the bar (scrollIntoView would move the whole page sideways).
    const chip = bar.children[i];
    if (chip) bar.scrollTo({ left: chip.offsetLeft - (bar.clientWidth - chip.offsetWidth) / 2, behavior: reduced ? 'auto' : 'smooth' });
}

const card = $('roomCard');
let focused = null;
function visit(id, { in3d = false } = {}) {
    const spot = spots.get(Number(id));
    if (!spot) return false;
    closeCard();
    walkTo(spot.stand.x, spot.stand.z, spot.yaw, () => { showCard(spot); if (in3d && spot.p.model) show3d(spot.p); }, 2.6, spot.pitch);
    return true;
}
function showCard({ p, section, art }) {
    focused = { p, art };
    art.material.emissiveIntensity = art.userData.glow + 0.25;
    $('roomCardImg').src = p.image || '';
    $('roomCardImg').hidden = !p.image;
    $('roomCardSection').textContent = section;
    $('roomCardName').textContent = p.name;
    const price = $('roomCardPrice');
    price.innerHTML = '';
    price.append(Object.assign(document.createElement('bdi'), { textContent: money(p.final_price) }));
    if (p.discount_price && p.final_price < p.price) {
        const was = document.createElement('s');
        was.append(Object.assign(document.createElement('bdi'), { textContent: money(p.price) }));
        price.append(was);
    }
    $('roomCardOpen').href = p.url;
    $('roomCard3dBtn').hidden = !p.model;
    $('roomCard3dBtn').textContent = T.see3d;
    hide3d();
    $('roomCardAdd').disabled = false;
    $('roomCardAdd').hidden = !!p.has_options;
    $('roomCardMsg').textContent = p.has_options ? T.options : '';
    card.hidden = false;
}
function closeCard() { if (focused?.art) focused.art.material.emissiveIntensity = focused.art.userData.glow; hide3d(); card.hidden = true; focused = null; }

// The product in 3D inside its card (you turn it with a finger) and, on a phone, "place it at home" with the camera.
// One viewer is made once and reused for every product.
const box3d = $('roomCard3d');
let viewerReady = null, viewer = null, note = null, wait = null;
// Models made from a photo have no real size: the scale that makes them the size the shop entered (width, depth, height).
const scales = new Map();
function modelScale(p) {
    const size = p.model_size;
    if (!size || !(size.w || size.d || size.h)) return Promise.resolve('1 1 1');
    if (!scales.has(p.id)) scales.set(p.id, new Promise((resolve) => gltf.load(p.model, (loaded) => {
        const dims = new THREE.Box3().setFromObject(loaded.scene).getSize(new THREE.Vector3());
        const ratios = [[size.w, dims.x], [size.d, dims.z], [size.h, dims.y]].filter(([cm, m]) => cm && m > 0).map(([cm, m]) => cm / 100 / m);
        const k = ratios.length ? ratios.reduce((a, b) => a + b, 0) / ratios.length : 1;
        resolve(Math.abs(k - 1) > 0.02 ? `${k} ${k} ${k}` : '1 1 1');
    }, undefined, () => resolve('1 1 1'))));
    return scales.get(p.id);
}
function hide3d() { box3d.hidden = true; card.classList.remove('with-3d'); $('roomCard3dBtn').textContent = T.see3d; if (viewer) viewer.autoRotate = false; }
async function show3d(p) {
    if (!p?.model) return;
    box3d.hidden = false; card.classList.add('with-3d');
    $('roomCard3dBtn').textContent = T.hide3d;
    if (!viewer) {
        wait = Object.assign(document.createElement('p'), { className: 'room-card-3d-wait', textContent: T.loading3d });
        box3d.append(wait);
        viewerReady ??= import(window.OzmanModelViewer).catch(() => null);
        await viewerReady;
        await new Promise((r) => requestAnimationFrame(() => requestAnimationFrame(r)));   // the card at its new size first
        viewer = document.createElement('model-viewer');
        Object.entries({ ar: '', 'ar-modes': 'webxr scene-viewer quick-look', 'ar-placement': 'floor', 'ar-scale': 'fixed',
            'camera-controls': '', 'touch-action': 'pan-y', 'shadow-intensity': '1', exposure: '1' }).forEach(([k, v]) => viewer.setAttribute(k, v));
        const place = Object.assign(document.createElement('button'), { type: 'button', className: 'room-card-place', textContent: T.placeHome });
        place.slot = 'ar-button';
        viewer.append(place);
        note = Object.assign(document.createElement('p'), { className: 'room-card-3d-note' });
        viewer.addEventListener('load', () => {
            wait.hidden = true;
            note.textContent = viewer.canActivateAR ? '' : T.phoneOnly;
            // The card changed size while the viewer started: a tiny size change makes it draw at its real size.
            viewer.style.width = '99.9%';
            requestAnimationFrame(() => { viewer.style.width = ''; });
        });
        box3d.append(viewer, note);
    }
    if (focused?.p !== p) return;
    viewer.alt = p.name;
    if (viewer.getAttribute('src') !== p.model) {
        wait.hidden = false;
        // Set the true size before the model loads (changing it afterwards upsets the viewer), so "at home" is life-size.
        viewer.setAttribute('scale', await modelScale(p));
        if (focused?.p !== p) return;
        viewer.src = p.model;
    }
    viewer.autoRotate = true;   // only once it has a model (turning an empty viewer trips it up)
}
$('roomCard3dBtn').addEventListener('click', () => { if (!focused) return; if (box3d.hidden) show3d(focused.p); else hide3d(); });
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
    if ((d.page === 'product' || d.page === 'product_ar') && spots.has(Number(d.id))) { e.preventDefault(); visit(d.id, { in3d: d.page === 'product_ar' }); }
    else if (d.page === 'shop' && Number(d.id) === Number(data.shop.id)) e.preventDefault();
});
window.OzmanRoom = { visit, focused: () => focused?.p?.id ?? null, theme: THEMES[data.shop?.type] ? data.shop.type : 'general', sections: () => sections.map((s) => s.name) };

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
    camera.position.set(me.x, EYE + me.bob, me.z);
    camera.rotation.set(me.pitch, me.yaw, 0);
    for (const t of turning) t.rotation.y += dt * 0.6;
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
    setTimeout(() => $('roomWelcome').classList.add('gone'), 1600);
    walkTo(0, -1.2, 0, null, 2.2);
    // Opened by Fulla with ?product=ID: go straight to it.
    const query = new URLSearchParams(location.search);
    const asked = Number(query.get('product'));
    if (asked) setTimeout(() => visit(asked, { in3d: query.has('ar') }), reduced ? 0 : 3400);
})();
