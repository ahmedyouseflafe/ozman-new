// Clothes in 3D: each piece hangs on a hanger that sways and turns (or turns as its real 3D model, when the shop
// has one). The same look in the quick view (a model can be turned by hand there) and in the bag.
const ready = (fn) => (window.OzmanMeal ? fn() : window.addEventListener('ozmeal:ready', fn, { once: true }));

ready(() => {
    const { thumb } = window.OzmanMeal;
    const spec = (data, extra = {}) => (data.model ? { kind: 'model', src: data.model, poster: data.image, alt: data.name, ...extra }
        : data.image ? { kind: (window.OzmanMeal.hangs?.(data.name) ?? true) ? 'hanger' : 'card', image: data.image, ...extra } : null);

    // The cards: the photo becomes the piece on its hanger.
    document.querySelectorAll('.fashion-photo').forEach((button) => {
        const s = spec(button.dataset);
        if (s) thumb(button, s);
    });

    // The quick view: a bigger hanger, or the model you can turn.
    const image = document.getElementById('quickImage');
    const layer = document.getElementById('quickLayer');
    let quick = null, stage = null;
    if (image && layer) {
        const media = document.createElement('div');
        media.className = 'quick-media';
        image.replaceWith(media);
        stage = document.createElement('div');
        stage.className = 'quick-3d';
        stage.hidden = true;
        media.append(image, stage);
        new MutationObserver(() => {
            quick?.destroy(); quick = null;
            if (!layer.classList.contains('open')) return;
            const button = document.querySelector(`.preview[data-id="${image.dataset.productId}"]`);
            const s = button ? spec(button.dataset, { interactive: true }) : null;
            stage.hidden = !s;
            image.classList.toggle('behind-3d', !!s);
            if (s) quick = thumb(stage, s);
        }).observe(layer, { attributes: true, attributeFilter: ['class'] });
    }

    // The bag: each row with its piece turning next to its name.
    const items = document.getElementById('cartItems');
    let rows = [];
    const drawBag = () => {
        rows.forEach((t) => t.destroy()); rows = [];
        items.querySelectorAll('.cart-thumb').forEach((box) => {
            if (box.dataset.image) box.innerHTML = `<img src="${box.dataset.image.replace(/"/g, '&quot;')}" alt="">`;
            const s = spec(box.dataset);
            if (s) rows.push(thumb(box, s));
        });
    };
    if (items) { new MutationObserver(drawBag).observe(items, { childList: true }); drawBag(); }
});
