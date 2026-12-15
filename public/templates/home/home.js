/* The "home" look: the dots on a room's photo, the card of the piece under a dot, and "take the whole room". */
(() => {
    const start = () => {
        const S = window.OzShowroom;
        if (!S) return;
        document.querySelectorAll('.hm-room').forEach((room) => {
            const photo = room.querySelector('.hm-photo'), pop = room.querySelector('.hm-pop');
            const dots = [...room.querySelectorAll('.hm-dot')], rows = [...room.querySelectorAll('[data-row]')];
            let shown = null;
            const mark = (id) => {
                dots.forEach((d) => d.classList.toggle('on', d.dataset.spot === String(id)));
                rows.forEach((r) => r.classList.toggle('on', r.dataset.row === String(id)));
            };
            const hide = () => { pop.hidden = true; shown = null; mark(null); };
            const show = (dot) => {
                const piece = S.pieces[dot.dataset.spot];
                if (!piece) return;
                if (shown === dot) { hide(); return; }
                shown = dot;
                mark(piece.id);
                pop.replaceChildren();
                const shot = piece.image ? Object.assign(document.createElement('img'), { src: piece.image, alt: '' }) : Object.assign(document.createElement('span'), { className: 'sr-noshot', textContent: piece.name.slice(0, 1) });
                const words = document.createElement('div');
                words.append(Object.assign(document.createElement('b'), { textContent: piece.name }), Object.assign(document.createElement('small'), { textContent: S.money(piece.price) }));
                const act = Object.assign(document.createElement('div'), { className: 'hm-pop-act' });
                const add = Object.assign(document.createElement('button'), { type: 'button', textContent: room.dataset.sayAdd });
                const more = Object.assign(document.createElement('button'), { type: 'button', textContent: room.dataset.sayDetails });
                add.onclick = () => { S.add(piece); hide(); };
                more.onclick = () => { hide(); S.openPiece(piece); };
                act.append(add, more);
                pop.append(shot, words, act);
                // Beside the dot, kept inside the photo: to the side with more room, and not past the top or bottom.
                const x = parseFloat(dot.style.getPropertyValue('--x')), y = parseFloat(dot.style.getPropertyValue('--y'));
                const w = photo.clientWidth, h = photo.clientHeight, card = 240, tall = 150;
                const left = x > 55 ? (x / 100) * w - card - 30 : (x / 100) * w + 30;
                pop.style.setProperty('--px', Math.max(10, Math.min(w - card - 10, left)) + 'px');
                pop.style.setProperty('--py', Math.max(10, Math.min(h - tall - 10, (y / 100) * h - tall / 2)) + 'px');
                pop.hidden = false;
            };
            dots.forEach((dot) => dot.addEventListener('click', (e) => { e.stopPropagation(); show(dot); }));
            // The list and the photo point at each other.
            rows.forEach((row) => {
                row.addEventListener('mouseenter', () => { if (!shown) mark(row.dataset.row); });
                row.addEventListener('mouseleave', () => { if (!shown) mark(null); });
            });
            photo.addEventListener('click', (e) => { if (!e.target.closest('.hm-pop, .hm-dot')) hide(); });
            const take = room.querySelector('[data-take]');
            take?.addEventListener('click', () => {
                take.dataset.take.split(',').forEach((id) => { if (S.pieces[id]) S.add(S.pieces[id]); });
                S.toast(room.dataset.sayTaken);
            });
        });
        // On a phone the page's floating buttons step aside, and the assistant's robot rests small in the top corner, for
        // as long as the rooms are on screen: there they would sit on the photos' dots and on the lists. Back after the rooms.
        const catalogue = document.getElementById('srCatalog');
        if (document.querySelector('.hm-hero') && catalogue) {
            let queued = false;
            const check = () => {
                queued = false;
                const on = catalogue.getBoundingClientRect().top > window.innerHeight * 0.55;
                if (on === document.body.classList.contains('sr-in-show')) return;
                document.body.classList.toggle('sr-in-show', on);
                if (on) { document.body.dataset.flyPhoneTop = '0.092'; document.body.dataset.flyPhoneSide = 'right'; } else { delete document.body.dataset.flyPhoneTop; delete document.body.dataset.flyPhoneSide; }
                window.dispatchEvent(new Event('resize'));
            };
            window.addEventListener('scroll', () => { if (!queued) { queued = true; requestAnimationFrame(check); } }, { passive: true });
            check();
        }
        document.addEventListener('keydown', (e) => { if (e.key === 'Escape') document.querySelectorAll('.hm-pop:not([hidden])').forEach((p) => { p.hidden = true; }); });
    };
    if (window.OzShowroom) start(); else window.addEventListener('ozshowroom:ready', start, { once: true });
})();
