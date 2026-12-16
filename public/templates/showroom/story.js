/* A piece's story at the top of the showroom look: pictures of the piece drawn ahead are played by the scroll (it comes
   apart, changes colour, settles), while the page's colour and a giant headline change chapter by chapter.
   Pictures, not live 3D: the same on every phone, and nothing to stutter. */
(() => {
    const story = document.getElementById('stStory');
    if (!story) return;
    const canvas = document.getElementById('stCanvas'), ctx = canvas.getContext('2d');
    // A film has a tall cut for upright screens; the choice is made once, when the page opens.
    const tall = story.dataset.baseTall && window.matchMedia('(max-aspect-ratio: 4/5)').matches;
    const count = Number(tall ? story.dataset.countTall : story.dataset.count) || 0, base = tall ? story.dataset.baseTall : story.dataset.base;
    if (tall) { canvas.width = Number(story.dataset.h) || 720; canvas.height = Number(story.dataset.w) || 1280; story.classList.add('st-tall'); }
    const chapters = [...story.querySelectorAll('.st-ch')].map((el) => ({ el, from: Number(el.dataset.from) || 0, bg: el.dataset.bg, ink: el.dataset.ink, accent: el.dataset.accent }));
    const fill = document.getElementById('stBarFill');
    const still = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const frames = new Array(count);
    const url = (i) => `${base}${String(i).padStart(3, '0')}.webp`;
    let shown = -1, wanted = 0, chapter = -1, queued = false, inside = false;

    const paint = () => {
        // The picture asked for, or the nearest one that has arrived.
        let i = wanted;
        for (let d = 0; d < count && !(frames[i] && frames[i].ok); d++) { i = wanted - d >= 0 && frames[wanted - d]?.ok ? wanted - d : (wanted + d < count && frames[wanted + d]?.ok ? wanted + d : -1); if (i >= 0) break; i = wanted; }
        if (i < 0 || !frames[i]?.ok || i === shown) return;
        shown = i;
        ctx.clearRect(0, 0, canvas.width, canvas.height);
        ctx.drawImage(frames[i], 0, 0, canvas.width, canvas.height);
    };
    const load = (i) => {
        if (frames[i]) return;
        const img = new Image();
        img.decoding = 'async';
        img.onload = () => { img.ok = true; if (Math.abs(i - wanted) < 6 || shown < 0) paint(); };
        img.src = url(i);
        frames[i] = img;
    };
    // The first picture at once, then a coarse pass over the whole story, then the rest: a scroll never meets a gap.
    load(0);
    const rest = [];
    for (const step of [8, 4, 2, 1]) for (let i = 0; i < count; i += step) if (!rest.includes(i)) rest.push(i);
    let next = 0;
    const pump = () => { for (let k = 0; k < 6 && next < rest.length; k++) load(rest[next++]); if (next < rest.length) setTimeout(pump, 60); };
    pump();

    const wear = (c) => {
        const body = document.body.style;
        if (!c) { ['--sr-bg', '--sr-ink', '--sr-soft', '--sr-accent-story'].forEach((k) => body.removeProperty(k)); body.removeProperty('background-color'); if (story.dataset.accent0) body.setProperty('--sr-accent', story.dataset.accent0); return; }
        body.setProperty('--sr-bg', c.bg); body.setProperty('--sr-ink', c.ink);
        body.setProperty('--sr-soft', c.ink); body.setProperty('--sr-accent', c.accent);
        body.backgroundColor = c.bg;
        document.querySelector('meta[name="theme-color"]')?.setAttribute('content', c.bg);
    };
    story.dataset.accent0 = getComputedStyle(document.body).getPropertyValue('--sr-accent').trim();
    let goal = 0, at = 0, gliding = false;
    const step = () => {
        const gap = goal - at;
        at = Math.abs(gap) < 0.4 ? goal : at + gap * 0.16;
        wanted = Math.round(at);
        // The picture wanted and its neighbours are asked for at once, whatever the background loading has reached.
        for (let d = -3; d <= 5; d++) if (wanted + d >= 0 && wanted + d < count) load(wanted + d);
        paint();
        if (at !== goal) requestAnimationFrame(step); else gliding = false;
    };
    const glide = () => { if (!gliding) { gliding = true; requestAnimationFrame(step); } };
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
    window.addEventListener('resize', onScroll);
    tick();
})();
