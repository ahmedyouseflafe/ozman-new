/* The "luxe" look: the arrows of each hall slide its row of pieces, and hide where there is nothing more that way. */
(() => {
    document.querySelectorAll('.lx-hall').forEach((hall) => {
        const rail = hall.querySelector('.lx-rail'), [back, on] = hall.querySelectorAll('[data-rail]');
        if (!rail || !back) return;
        const rtl = getComputedStyle(rail).direction === 'rtl';
        const mark = () => {
            const far = rail.scrollWidth - rail.clientWidth, at = Math.abs(rail.scrollLeft);
            hall.classList.toggle('is-still', far < 8);
            back.disabled = at < 8;
            on.disabled = at > far - 8;
        };
        const slide = (way) => rail.scrollBy({ left: way * (rtl ? -1 : 1) * Math.max(240, rail.clientWidth * 0.82), behavior: 'smooth' });
        back.addEventListener('click', () => slide(-1));
        on.addEventListener('click', () => slide(1));
        rail.addEventListener('scroll', mark, { passive: true });
        window.addEventListener('resize', mark);
        mark();
    });
})();
