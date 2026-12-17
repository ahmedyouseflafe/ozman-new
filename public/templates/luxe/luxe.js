/* The "luxe" look: the arrows of each hall slide its row of pieces (and hide where there is nothing more that way),
   and "see all" lays the hall out as a grid. */
(() => {
    document.querySelectorAll('.lx-hall').forEach((hall) => {
        const rail = hall.querySelector('.lx-rail'), [back, on] = hall.querySelectorAll('[data-rail]');
        if (!rail || !back) return;
        const rtl = getComputedStyle(rail).direction === 'rtl';
        const all = hall.querySelector('[data-hall-all]');
        const mark = () => {
            if (hall.classList.contains('is-open')) return;
            const far = rail.scrollWidth - rail.clientWidth, at = Math.abs(rail.scrollLeft);
            // A row that already shows every piece needs neither arrows nor "see all".
            hall.classList.toggle('is-still', far < 8);
            back.disabled = at < 8;
            on.disabled = at > far - 8;
        };
        const slide = (way) => rail.scrollBy({ left: way * (rtl ? -1 : 1) * Math.max(240, rail.clientWidth * 0.82), behavior: 'smooth' });
        back.addEventListener('click', () => slide(-1));
        on.addEventListener('click', () => slide(1));
        // "See all" lays the row out as a grid, every piece in view; again, and it is a row once more.
        all?.addEventListener('click', () => {
            const open = hall.classList.toggle('is-open');
            all.textContent = open ? all.dataset.less : all.dataset.more;
            all.setAttribute('aria-expanded', open ? 'true' : 'false');
            if (open) rail.scrollLeft = 0; else { mark(); hall.scrollIntoView({ block: 'nearest', behavior: 'smooth' }); }
        });
        rail.addEventListener('scroll', mark, { passive: true });
        window.addEventListener('resize', mark);
        mark();
    });
})();
