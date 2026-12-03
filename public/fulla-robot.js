/*
 * Fulla the robot, drawn the same way as in the app (lib/widgets/fulla_bot/bot_painter.dart): a white helmet head with a
 * dark face screen (glowing eyes with lashes, a smile, pink cheeks), headphone ears, an antenna ending in a flower, a
 * ponytail, a round body with a heart light and floating arms, in a 100×120 box.
 * Every <canvas class="oz-bot"> on the page is drawn; its .oz-av parent's data-state (idle | listening | thinking |
 * speaking, set by window.OzmanAvatar) picks her face, like the app's moods.
 */
(() => {
    if (window.OzmanRobot) return;
    const SHELL = '#F7FAFC', SHADE = '#CAD6E0', ACCENT = '#08DEF4', DEEP = '#1FA8EE', PINK = '#FF7EB6', LED = '#7FF4FF';
    const rgba = (hex, a) => { const n = parseInt(hex.slice(1), 16); return `rgba(${n >> 16},${(n >> 8) & 255},${n & 255},${a})`; };
    const TAU = Math.PI * 2;

    const heart = (ctx, cx, cy, size) => {
        const s = size / 2;
        ctx.beginPath();
        ctx.moveTo(cx, cy + s * 0.9);
        ctx.bezierCurveTo(cx - s * 1.6, cy - s * 0.2, cx - s * 0.7, cy - s * 1.35, cx, cy - s * 0.45);
        ctx.bezierCurveTo(cx + s * 0.7, cy - s * 1.35, cx + s * 1.6, cy - s * 0.2, cx, cy + s * 0.9);
        ctx.closePath();
    };
    const rrect = (ctx, x, y, w, h, r) => { ctx.beginPath(); ctx.roundRect ? ctx.roundRect(x, y, w, h, r) : ctx.rect(x, y, w, h); };
    const glowFill = (ctx, color, blur, draw) => { ctx.save(); ctx.filter = `blur(${blur}px)`; ctx.fillStyle = color; draw(); ctx.fill(); ctx.restore(); };

    function paint(ctx, pose, k) {
        const t = pose.time;
        // Thruster glow under her.
        {
            const flicker = 0.85 + 0.15 * Math.sin(t * 23), strength = (0.35 + pose.thrust * 0.65) * flicker;
            const w = 30 + 10 * pose.thrust, h = 12 + 8 * pose.thrust;
            const g = ctx.createRadialGradient(50, 112, 0, 50, 112, w / 2);
            g.addColorStop(0, rgba(ACCENT, 0.75 * strength)); g.addColorStop(0.5, rgba(DEEP, 0.25 * strength)); g.addColorStop(1, rgba(ACCENT, 0));
            ctx.save(); ctx.filter = `blur(${3 * k}px)`; ctx.fillStyle = g; ctx.beginPath(); ctx.ellipse(50, 112, w / 2, h / 2, 0, 0, TAU); ctx.fill(); ctx.restore();
        }
        // Ponytail, swinging a little, with its pink hair tie.
        {
            const sw = Math.sin(t * 2.4) * 4;
            const g = ctx.createLinearGradient(0, 28, 0, 72); g.addColorStop(0, DEEP); g.addColorStop(1, '#6E5BFF');
            ctx.fillStyle = g; ctx.beginPath(); ctx.moveTo(80, 30);
            ctx.bezierCurveTo(96, 30, 98 + sw, 52, 90 + sw, 66); ctx.bezierCurveTo(88 + sw, 70, 84 + sw, 66, 86 + sw * 0.8, 60);
            ctx.bezierCurveTo(90, 48, 88, 38, 78, 36); ctx.closePath(); ctx.fill();
            ctx.fillStyle = PINK; ctx.beginPath(); ctx.arc(84, 33, 3.2, 0, TAU); ctx.fill();
        }
        // Arms.
        for (const [x, angle, mirror] of [[29, pose.leftArm, false], [71, pose.rightArm, true]]) {
            ctx.save(); ctx.translate(x, 86); ctx.rotate(mirror ? -angle : angle);
            const g = ctx.createLinearGradient(-4.5, 0, 4.5, 0); g.addColorStop(0, SHELL); g.addColorStop(1, SHADE);
            ctx.fillStyle = g; rrect(ctx, -4.5, 0, 9, 19, 4.5); ctx.fill();
            ctx.fillStyle = ACCENT; ctx.beginPath(); ctx.arc(0, 20, 4.6, 0, TAU); ctx.fill();
            ctx.fillStyle = 'rgba(255,255,255,0.7)'; ctx.beginPath(); ctx.arc(-1.4, 18.6, 1.4, 0, TAU); ctx.fill();
            ctx.restore();
        }
        // Body with a belt line and the heart light, beating softly.
        {
            const g = ctx.createRadialGradient(41.6, 84, 0, 50, 92, 26); g.addColorStop(0, SHELL); g.addColorStop(1, SHADE);
            ctx.fillStyle = g; ctx.beginPath(); ctx.ellipse(50, 92, 21, 16, 0, 0, TAU); ctx.fill();
            ctx.strokeStyle = rgba(ACCENT, 0.8); ctx.lineWidth = 1.6; ctx.beginPath(); ctx.ellipse(50, 86, 20, 11, 0, 0.15, Math.PI - 0.15); ctx.stroke();
            const beat = 1 + 0.08 * Math.sin(t * 6);
            ctx.save(); ctx.translate(50, 95); ctx.scale(beat, beat);
            glowFill(ctx, rgba(PINK, 0.55), 2.5 * k, () => heart(ctx, 0, 0, 9));
            ctx.fillStyle = PINK; heart(ctx, 0, 0, 7); ctx.fill(); ctx.restore();
        }
        // Antenna with the flower (her name, Fulla, is a flower).
        {
            const bob = Math.sin(t * 3.1) * 2.5, tx = 50 + bob, ty = 4;
            ctx.strokeStyle = SHADE; ctx.lineWidth = 2.2; ctx.lineCap = 'round'; ctx.beginPath(); ctx.moveTo(50, 16); ctx.lineTo(tx, ty); ctx.stroke();
            ctx.fillStyle = PINK;
            for (let i = 0; i < 5; i++) { const a = i * TAU / 5 + t * 0.6; ctx.beginPath(); ctx.arc(tx + Math.cos(a) * 3.6, ty + Math.sin(a) * 3.6, 3, 0, TAU); ctx.fill(); }
            ctx.fillStyle = '#FFD45C'; ctx.beginPath(); ctx.arc(tx, ty, 2.4, 0, TAU); ctx.fill();
        }
        // Headphone ears.
        for (const x of [11, 89]) {
            const g = ctx.createLinearGradient(0, 33, 0, 55); g.addColorStop(0, ACCENT); g.addColorStop(1, DEEP);
            ctx.fillStyle = g; rrect(ctx, x - 7, 33, 14, 22, 7); ctx.fill();
            ctx.fillStyle = 'rgba(255,255,255,0.75)'; ctx.beginPath(); ctx.arc(x, 44, 3, 0, TAU); ctx.fill();
        }
        // Head, its shadow on the body and the shine on top.
        {
            ctx.save(); ctx.filter = `blur(${3 * k}px)`; ctx.fillStyle = 'rgba(0,0,0,0.25)'; rrect(ctx, 11, 17, 78, 60, 28); ctx.fill(); ctx.restore();
            const g = ctx.createRadialGradient(32.5, 26, 0, 50, 44, 50); g.addColorStop(0, '#FFFFFF'); g.addColorStop(0.45, SHELL); g.addColorStop(1, SHADE);
            ctx.fillStyle = g; rrect(ctx, 11, 14, 78, 60, 28); ctx.fill();
            ctx.strokeStyle = 'rgba(255,255,255,0.9)'; ctx.lineWidth = 3; ctx.lineCap = 'round';
            ctx.beginPath(); ctx.ellipse(42, 30, 22, 11, 0, Math.PI * 1.05, Math.PI * 1.6); ctx.stroke();
        }
        face(ctx, pose, k);
    }

    function face(ctx, pose, k) {
        const t = pose.time;
        const g = ctx.createLinearGradient(19, 27, 81, 67); g.addColorStop(0, '#14283A'); g.addColorStop(1, '#03080D');
        ctx.fillStyle = g; rrect(ctx, 19, 27, 62, 40, 18); ctx.fill();
        ctx.strokeStyle = rgba(ACCENT, 0.35); ctx.lineWidth = 1.2; rrect(ctx, 19, 27, 62, 40, 18); ctx.stroke();
        ctx.save(); rrect(ctx, 19, 27, 62, 40, 18); ctx.clip();
        ctx.fillStyle = 'rgba(255,255,255,0.05)'; ctx.beginPath(); ctx.moveTo(26, 28); ctx.lineTo(40, 28); ctx.lineTo(28, 66); ctx.lineTo(18, 66); ctx.closePath(); ctx.fill();

        const lx = Math.max(-1, Math.min(1, pose.lookX)) * 4, ly = Math.max(-1, Math.min(1, pose.lookY)) * 2.5;
        const eyes = [[38 + lx, 45 + ly], [62 + lx, 45 + ly]];
        const warm = ['happy', 'love', 'party'].includes(pose.mood) ? 0.75 : 0.4;
        for (const [cx, cy] of [[30, 56], [70, 56]]) {
            glowFill(ctx, rgba(PINK, warm), 2.2 * k, () => { ctx.beginPath(); ctx.ellipse(cx + lx * 0.4, cy + ly * 0.4, 5, 2.75, 0, 0, TAU); });
        }
        const led = LED, glow = rgba(LED, 0.55);
        switch (pose.mood) {
            case 'happy':
                for (const [ex, ey] of eyes) {
                    ctx.save(); ctx.filter = `blur(${2 * k}px)`; ctx.strokeStyle = glow; ctx.lineWidth = 2.6; ctx.lineCap = 'round';
                    ctx.beginPath(); ctx.ellipse(ex, ey + 2, 5, 4.5, 0, Math.PI * 1.1, Math.PI * 1.9); ctx.stroke(); ctx.restore();
                    ctx.strokeStyle = led; ctx.lineWidth = 2.6; ctx.lineCap = 'round'; ctx.beginPath(); ctx.ellipse(ex, ey + 2, 5, 4.5, 0, Math.PI * 1.1, Math.PI * 1.9); ctx.stroke();
                }
                break;
            case 'think':
                ctx.fillStyle = led;
                for (const [ex, ey] of eyes) for (let i = 0; i < 3; i++) {
                    const a = t * 5 + i * TAU / 3; ctx.beginPath(); ctx.arc(ex + Math.cos(a) * 3.2, ey + Math.sin(a) * 3.2, 1.5 + (i === 0 ? 0.6 : 0), 0, TAU); ctx.fill();
                }
                break;
            case 'listen':
                for (const [ex, ey] of eyes) {
                    glowFill(ctx, glow, 2.4 * k, () => { ctx.beginPath(); ctx.arc(ex, ey, 6.2, 0, TAU); });
                    ctx.fillStyle = led; ctx.beginPath(); ctx.arc(ex, ey, 5, 0, TAU); ctx.fill();
                    ctx.fillStyle = '#fff'; ctx.beginPath(); ctx.arc(ex - 1.6, ey - 1.8, 1.5, 0, TAU); ctx.fill();
                }
                break;
            default: {
                const open = Math.max(0.08, Math.min(1, 1 - pose.blink));
                for (const [ex, ey] of eyes) {
                    const h = 11 * open;
                    glowFill(ctx, glow, 2.4 * k, () => rrect(ctx, ex - 4.95, ey - h / 2 - 1.2, 9.9, h + 2.4, 4));
                    ctx.fillStyle = led; rrect(ctx, ex - 3.75, ey - h / 2, 7.5, h, Math.min(4, h / 2)); ctx.fill();
                    if (open > 0.5) { ctx.fillStyle = '#fff'; ctx.beginPath(); ctx.arc(ex - 1.4, ey - 2.4, 1.2, 0, TAU); ctx.fill(); }
                }
                ctx.strokeStyle = led; ctx.lineWidth = 1.5; ctx.lineCap = 'round';
                const top = -5.5 * open, [[ax, ay], [bx, by]] = eyes;
                for (const [x1, y1, x2, y2] of [[ax - 3.5, ay + top + 0.5, ax - 6.5, ay + top - 1.8], [ax - 1.5, ay + top, ax - 3.2, ay + top - 2.8],
                    [bx + 3.5, by + top + 0.5, bx + 6.5, by + top - 1.8], [bx + 1.5, by + top, bx + 3.2, by + top - 2.8]]) {
                    ctx.beginPath(); ctx.moveTo(x1, y1); ctx.lineTo(x2, y2); ctx.stroke();
                }
            }
        }
        mouth(ctx, pose, 50 + lx * 0.5, 58 + ly * 0.5, k);
        ctx.restore();
    }

    function mouth(ctx, pose, x, y, k) {
        ctx.fillStyle = LED; ctx.strokeStyle = LED; ctx.lineCap = 'round';
        if (pose.mouth > 0.05) {
            const h = 1.8 + pose.mouth * 5.5, w = 7 + pose.mouth * 2;
            glowFill(ctx, rgba(LED, 0.5), 2 * k, () => { ctx.beginPath(); ctx.ellipse(x, y, w / 2 + 1, h / 2 + 1, 0, 0, TAU); });
            ctx.fillStyle = LED; ctx.beginPath(); ctx.ellipse(x, y, w / 2, h / 2, 0, 0, TAU); ctx.fill();
            return;
        }
        switch (pose.mood) {
            case 'listen':
                for (let i = -1; i <= 1; i++) {
                    const h = 2.5 + 3.5 * Math.abs(0.5 + 0.5 * Math.sin(pose.time * 11 + i * 1.7));
                    rrect(ctx, x + i * 3.6 - 1.1, y - h / 2, 2.2, h, 1.1); ctx.fill();
                }
                break;
            case 'happy':
                ctx.beginPath(); ctx.moveTo(x - 6, y - 2); ctx.quadraticCurveTo(x, y + 7, x + 6, y - 2); ctx.closePath(); ctx.fill();
                ctx.fillStyle = PINK; ctx.beginPath(); ctx.ellipse(x, y + 2.2, 2.5, 1.1, 0, 0, TAU); ctx.fill();
                break;
            case 'think':
                ctx.lineWidth = 2; ctx.beginPath(); ctx.moveTo(x - 3, y); ctx.lineTo(x + 3, y); ctx.stroke();
                break;
            default:
                ctx.lineWidth = 2.2; ctx.beginPath(); ctx.ellipse(x, y - 2.5, 5, 3.5, 0, 0.25, Math.PI - 0.25); ctx.stroke();
        }
    }

    // One loop draws every robot on the page; each keeps its own blink and arm wave.
    const bots = new Map();
    const reduced = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
    const moodOf = (state) => ({listening: 'listen', thinking: 'think', speaking: 'happy', happy: 'happy'}[state] || 'idle');
    function frame(now) {
        for (const [canvas, bot] of bots) {
            if (!canvas.isConnected) { bots.delete(canvas); continue; }
            const box = canvas.getBoundingClientRect();
            if (!box.width || !box.height) continue;
            const dpr = Math.min(3, window.devicePixelRatio || 1);
            const w = Math.round(box.width * dpr), h = Math.round(box.height * dpr);
            if (canvas.width !== w || canvas.height !== h) { canvas.width = w; canvas.height = h; }
            const t = reduced ? 0 : (now - bot.born) / 1000;
            const state = canvas.closest('[data-state]')?.dataset.state || 'idle';
            if (now > bot.nextBlink) { bot.blinkAt = now; bot.nextBlink = now + 2600 + Math.random() * 2600; }
            const since = now - bot.blinkAt, blink = since < 160 ? Math.sin((since / 160) * Math.PI) : 0;
            const talking = state === 'speaking';
            const pose = {
                time: t, mood: talking ? 'idle' : moodOf(state), blink: reduced ? 0 : blink,
                mouth: talking && !reduced ? 0.35 + 0.65 * Math.abs(Math.sin(t * 9.5)) : 0,
                lookX: reduced ? 0 : Math.sin(t * 0.7) * 0.5, lookY: reduced ? 0 : Math.sin(t * 0.9) * 0.3,
                leftArm: 0.35 + (reduced ? 0 : 0.12 * Math.sin(t * 2.1)) + (talking ? 0.4 : 0),
                rightArm: (state === 'listening' ? 2.6 : 0.35) + (reduced ? 0 : 0.12 * Math.sin(t * 2.1 + 1)),
                thrust: canvas.closest('.oz-fly') ? 0.9 : 0.5,
            };
            const ctx = canvas.getContext('2d');
            ctx.setTransform(1, 0, 0, 1, 0, 0);
            ctx.clearRect(0, 0, w, h);
            // Fit the 100×120 drawing in the box, centred.
            const scale = Math.min(w / 100, h / 120);
            ctx.setTransform(scale, 0, 0, scale, (w - 100 * scale) / 2, (h - 120 * scale) / 2);
            paint(ctx, pose, scale);
        }
        requestAnimationFrame(frame);
    }
    const mount = (root = document) => root.querySelectorAll('canvas.oz-bot').forEach((canvas) => {
        if (!bots.has(canvas)) bots.set(canvas, {born: performance.now() - Math.random() * 4000, nextBlink: performance.now() + 1500 + Math.random() * 2000, blinkAt: -1e9});
    });
    window.OzmanRobot = {mount};
    const start = () => { mount(); requestAnimationFrame(frame); new MutationObserver(() => mount()).observe(document.body, {childList: true, subtree: true}); };
    document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', start) : start();
})();
