(() => {
    'use strict';
    // "Write it for me": sends the page's photo, chosen shop and the words written so far, and puts the AI's text in the box.
    document.querySelectorAll('[data-ai-write]').forEach(button => {
        const form = button.closest('form');
        const box = form?.querySelector('textarea[name=caption]');
        const note = button.parentElement.querySelector('[data-ai-status]');
        if (!form || !box) return;
        const label = button.textContent;
        button.addEventListener('click', async () => {
            if (button.disabled) return;
            const body = new FormData();
            body.set('_token', form.elements._token?.value || '');
            const kind = form.elements.kind?.value;
            if (kind) body.set('kind', kind === 'story' ? 'story' : 'post');
            const shop = form.elements.shop_id?.value;
            if (shop) body.set('shop_id', shop);
            if (box.value.trim()) body.set('idea', box.value.trim());
            const file = form.aiImage || form.elements.media?.files?.[0];
            if (file && /^image\/(jpeg|png|webp)$/.test(file.type) && file.size <= 10 * 1024 * 1024) body.set('image', file, file.name);
            button.disabled = true; button.textContent = 'عم بكتب…'; if (note) note.textContent = '';
            try {
                const response = await fetch(button.dataset.aiWrite, {method: 'POST', body, headers: {Accept: 'application/json'}, credentials: 'same-origin'});
                let result = {};
                try { result = await response.json(); } catch (_) {}
                if (response.ok && result.caption) {
                    box.value = result.caption;
                    box.dispatchEvent(new Event('input', {bubbles: true}));
                    if (note) note.textContent = 'جاهز ✨ عدّل عليه زي ما بدك قبل النشر.';
                } else if (note) {
                    note.textContent = response.status === 419 ? 'انتهت الجلسة. حدّث الصفحة.' : result.message || 'ما قدرنا نكتب هلقيت، جرّب كمان شوي.';
                }
            } catch (_) {
                if (note) note.textContent = 'انقطع الاتصال، جرّب كمان مرة.';
            } finally {
                button.disabled = false; button.textContent = label;
            }
        });
    });
})();
