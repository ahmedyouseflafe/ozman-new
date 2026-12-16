/* A piece's story at the top of the showroom look: pictures of the piece drawn ahead are played by the scroll (it comes
   apart, changes colour, settles), while the page's colour and a giant headline change chapter by chapter.
   Pictures, not live 3D: the same on every phone, and nothing to stutter. */
(() => {
    const story = document.getElementById('stStory');
    if (!story) return;
    const canvas = document.getElementById('stCanvas'), ctx = canvas.getContext('2d');
    // A film has a tall cut for upright screens and a wide one for the rest; the screen's shape picks, also when it
    // changes later (a phone turned on its side, a window made wide after the page opened).
    const upright = () => Boolean(story.dataset.baseTall) && window.matchMedia('(max-aspect-ratio: 4/5)').matches;
    const wide = { w: canvas.width, h: canvas.height };
    let tall = upright(), count = 0, base = '', era = 0;
    const cut = () => {
        count = Number(tall ? story.dataset.countTall : story.dataset.count) || 0;
        base = tall ? story.dataset.baseTall : story.dataset.base;
        canvas.width = tall ? wide.h : wide.w;
        canvas.height = tall ? wide.w : wide.h;
        story.classList.toggle('st-tall', tall);
    };
    cut();
    const chapters = [...story.querySelectorAll('.st-ch')].map((el) => ({ el, from: Number(el.dataset.from) || 0, bg: el.dataset.bg, ink: el.dataset.ink, accent: el.dataset.accent }));
    const fill = document.getElementById('stBarFill');
    const still = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const url = (i) => `${base}${String(i).padStart(3, '0')}.webp?v=${(tall ? story.dataset.vTall : story.dataset.v) || 1}`;
    let shown = -1, wanted = 0, chapter = -1, queued = false, inside = false, heading = 1, goal = 0, at = 0;

    /* Each picture is fetched once (a small file kept in memory) and unpacked off the page's own thread into a ready
       bitmap shortly before the scroll reaches it. Drawing a ready bitmap takes well under a millisecond; unpacking a
       picture at the moment it is drawn takes a whole screen refresh, and that is what makes a film stutter.
       Only the bitmaps around the scroll are kept, so a long film does not fill a phone's memory. */
    let files = new Array(count);
    const ready = new Map(), making = new Set();
    const AHEAD = 40, BEHIND = 16, KEEP = AHEAD + 10;
    const bitmaps = typeof createImageBitmap === 'function';
    const near = (i) => { const d = (i - wanted) * heading; return d <= AHEAD && d >= -BEHIND; };

    const paint = () => {
        // The picture asked for, or the nearest ready one.
        let best = -1;
        for (let d = 0; d < count; d++) {
            if (wanted - d >= 0 && ready.has(wanted - d)) { best = wanted - d; break; }
            if (wanted + d < count && ready.has(wanted + d)) { best = wanted + d; break; }
        }
        // A picture from a far-off moment is not shown in its place (the film's first picture arrives first).
        if (best < 0 || best === shown || Math.abs(best - wanted) > KEEP) return;
        shown = best;
        ctx.drawImage(ready.get(best), 0, 0, canvas.width, canvas.height);
    };
    const unpack = (i) => {
        if (ready.has(i) || making.has(i) || !files[i] || !files[i].data) return;
        making.add(i);
        const mine = era;
        const done = (picture) => {
            if (mine !== era) { picture?.close?.(); return; }
            making.delete(i);
            if (!picture) return;
            if (!near(i) && Math.abs(i - wanted) > KEEP && i !== 0) { picture.close?.(); return; }
            ready.set(i, picture);
            if (shown < 0 || Math.abs(i - wanted) <= Math.abs(shown - wanted)) paint();
        };
        if (bitmaps) createImageBitmap(files[i].data).then(done, () => done(null));
        else { const img = new Image(); img.onload = () => done(img); img.onerror = () => done(null); img.src = URL.createObjectURL(files[i].data); }
    };
    const load = (i) => {
        if (files[i]) return;
        const file = files[i] = { data: null }, mine = era;
        fetch(url(i)).then((r) => (r.ok ? r.blob() : null)).then((blob) => { if (blob && mine === era) { file.data = blob; if (near(i) || i === 0) unpack(i); } }).catch(() => { if (mine === era) files[i] = null; });
    };
    // What the scroll is about to need is unpacked; what it has left far behind is let go.
    const tend = () => {
        for (let d = 0; d <= AHEAD; d++) { const i = wanted + d * heading; if (i >= 0 && i < count) { load(i); unpack(i); } }
        for (let d = 1; d <= BEHIND; d++) { const i = wanted - d * heading; if (i >= 0 && i < count) { load(i); unpack(i); } }
        for (const [i, picture] of ready) if (Math.abs(i - wanted) > KEEP && i !== shown) { picture.close?.(); ready.delete(i); }
    };
    // The first picture at once, then a coarse pass over the whole story, then the rest: a scroll never meets a gap.
    const fetchAll = () => {
        const mine = era, rest = [];
        load(0);
        for (const stride of [8, 4, 2, 1]) for (let i = 0; i < count; i += stride) if (!rest.includes(i)) rest.push(i);
        let next = 0;
        const pump = () => { if (mine !== era) return; for (let k = 0; k < 6 && next < rest.length; k++) load(rest[next++]); if (next < rest.length) setTimeout(pump, 60); };
        pump();
        tend();
    };
    fetchAll();
    // The other cut: everything of the old one is dropped and the film carries on from the same moment.
    const recut = () => {
        if (upright() === tall) return;
        const moment = count > 1 ? wanted / (count - 1) : 0;
        tall = !tall; era++;
        for (const picture of ready.values()) picture.close?.();
        ready.clear(); making.clear();
        cut();
        files = new Array(count);
        shown = -1; wanted = Math.round(moment * (count - 1)); at = goal = wanted;
        fetchAll();
    };

    const wear = (c) => {
        const body = document.body.style;
        if (!c) { ['--sr-bg', '--sr-ink', '--sr-soft', '--sr-accent-story'].forEach((k) => body.removeProperty(k)); body.removeProperty('background-color'); if (story.dataset.accent0) body.setProperty('--sr-accent', story.dataset.accent0); return; }
        body.setProperty('--sr-bg', c.bg); body.setProperty('--sr-ink', c.ink);
        body.setProperty('--sr-soft', c.ink); body.setProperty('--sr-accent', c.accent);
        body.backgroundColor = c.bg;
        document.querySelector('meta[name="theme-color"]')?.setAttribute('content', c.bg);
    };
    story.dataset.accent0 = getComputedStyle(document.body).getPropertyValue('--sr-accent').trim();
    /* The scroll says where the film should be; the film follows it the way a heavy door follows a hand: slowly, at an
       even pace, and it keeps moving for a moment after the hand stops. So a mouse wheel turned notch by notch plays as
       one continuous movement, not as a burst and a pause for every notch. */
    const EASE = 0.42;          // seconds: how long the film takes to close most of the distance to the scroll
    const PACE = 64;            // pictures a second at most while following (the film was shot at 24)
    let gliding = false, clock = 0;
    const step = (time) => {
        const dt = Math.min((time - clock) / 1000 || 0.016, 0.05);
        clock = time;
        const gap = goal - at;
        if (Math.abs(gap) > 0.5) heading = gap > 0 ? 1 : -1;
        // Far behind (a fling, a jump to the end) it may hurry; close by it keeps its pace.
        const limit = (Math.abs(gap) > 60 ? PACE * 3 : PACE) * dt;
        const move = Math.max(-limit, Math.min(limit, gap * (1 - Math.exp(-dt / EASE))));
        at = Math.abs(gap) < 0.06 ? goal : at + move;
        const now = Math.round(at);
        if (now !== wanted) { wanted = now; tend(); }
        paint();
        if (at !== goal) requestAnimationFrame(step); else gliding = false;
    };
    const glide = () => { if (!gliding) { gliding = true; clock = performance.now(); requestAnimationFrame(step); } };
    window.OzFilm = { get frame() { return shown; }, get goal() { return goal; }, get tall() { return tall; } };
    const tick = () => {
        queued = false;
        const rect = story.getBoundingClientRect(), room = rect.height - window.innerHeight;
        const p = Math.min(Math.max(-rect.top / room, 0), 1);
        const now = rect.bottom > window.innerHeight * 0.5 && rect.top < window.innerHeight * 0.5;
        // The scroll says where the film should be; the picture glides there through every picture in between, so a
        // mouse wheel's jumps (or a quick flick) play as motion and not as cuts.
        goal = still ? 0 : p * (count - 1);
        glide();
        let index = 0;
        chapters.forEach((c, i) => { if (p >= c.from - 0.0001) index = i; });
        if (now !== inside || (now && index !== chapter)) {
            inside = now;
            chapter = index;
            chapters.forEach((c, i) => c.el.classList.toggle('on', i === index));
            wear(now ? chapters[index] : null);
            // On a phone the page's floating buttons step aside for the story, and the assistant's robot rests small in the top corner.
            document.body.classList.toggle('sr-in-show', now);
            if (now) { document.body.dataset.flyPhoneTop = '0.092'; document.body.dataset.flyPhoneSide = 'right'; } else { delete document.body.dataset.flyPhoneTop; delete document.body.dataset.flyPhoneSide; }
            window.dispatchEvent(new Event('resize'));
        }
        if (fill) fill.style.width = (p * 100).toFixed(1) + '%';
        story.classList.toggle('is-moving', p > 0.02);
    };
    const onScroll = () => { if (!queued) { queued = true; requestAnimationFrame(tick); } };
    window.addEventListener('scroll', onScroll, { passive: true });
    window.addEventListener('resize', () => { recut(); onScroll(); });
    tick();
})();
