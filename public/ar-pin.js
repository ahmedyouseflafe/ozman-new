/* "See it in your room", inside the camera view (Android Chrome's in-page AR): a button that pins the piece where it
   stands, so a finger on the screen no longer moves it, and turns into "change place" to free it again.
   The camera views that are apps of the phone itself (iPhone's Quick Look, Google's Scene Viewer) take no buttons of ours. */
(() => {
    const lang = (document.documentElement.lang || 'ar').slice(0, 2);
    const T = {
        ar: { pin: 'ثبّتها هون', move: 'غيّر المكان', pinned: 'مثبّتة بمكانها ✓ لفّ حواليها وشوفها', free: 'حرّكها بإصبعك لوين ما بدك، وبإصبعين لفّها' },
        he: { pin: 'קבעו כאן', move: 'שנו מקום', pinned: 'קבוע במקום ✓ הסתובבו סביבו', free: 'הזיזו באצבע, ובשתי אצבעות סובבו' },
        en: { pin: 'Pin it here', move: 'Change place', pinned: 'Pinned in place ✓ walk around it', free: 'Drag it with a finger, turn it with two' },
    }[lang] || {};
    if (!document.getElementById('arPinCss')) {
        document.head.append(Object.assign(document.createElement('style'), { id: 'arPinCss', textContent: `
.ar-pin, .ar-pin-note, .ar-pin-block { display: none; }
model-viewer[ar-status="object-placed"] .ar-pin { display: inline-flex; }
model-viewer[ar-status="object-placed"] .ar-pin-note { display: block; }
model-viewer[ar-status="object-placed"] .ar-pin-block.on { display: block; }
.ar-pin-block { position: fixed; inset: 0; z-index: 5; background: transparent; touch-action: none; }
.ar-pin { position: fixed; z-index: 7; left: 50%; bottom: calc(28px + env(safe-area-inset-bottom, 0px)); transform: translateX(-50%); align-items: center; justify-content: center; gap: 8px;
    min-width: 200px; min-height: 58px; padding: 0 28px; border: 0; border-radius: 99px; background: #fbf6ec; color: #1d1a16; font: 800 17px/1 Cairo, system-ui, sans-serif; box-shadow: 0 10px 30px rgba(0, 0, 0, .35); }
.ar-pin.on { background: #1d1a16; color: #fbf6ec; }
.ar-pin-note { position: fixed; z-index: 6; left: 50%; bottom: calc(98px + env(safe-area-inset-bottom, 0px)); transform: translateX(-50%); max-width: 86vw; padding: 7px 16px; border-radius: 99px;
    background: rgba(29, 26, 22, .72); color: #fff; font: 700 13px/1.5 Cairo, system-ui, sans-serif; text-align: center; white-space: nowrap; pointer-events: none; }` }));
    }
    const dress = (viewer) => {
        if (viewer.dataset.arPin) return;
        viewer.dataset.arPin = '1';
        const block = Object.assign(document.createElement('div'), { className: 'ar-pin-block' });
        const note = Object.assign(document.createElement('p'), { className: 'ar-pin-note', textContent: T.free });
        const button = Object.assign(document.createElement('button'), { type: 'button', className: 'ar-pin', textContent: T.pin });
        let pinned = false;
        const set = (on) => {
            pinned = on;
            block.classList.toggle('on', on);
            button.classList.toggle('on', on);
            button.textContent = on ? T.move : T.pin;
            note.textContent = on ? T.pinned : T.free;
        };
        // A touch that starts on the button, or anywhere while pinned, is ours: the camera view does not take it as "move the piece".
        [block, button].forEach((el) => el.addEventListener('beforexrselect', (e) => e.preventDefault()));
        ['pointerdown', 'pointermove', 'touchstart', 'touchmove'].forEach((type) => block.addEventListener(type, (e) => { e.stopPropagation(); if (e.cancelable) e.preventDefault(); }, { passive: false }));
        button.addEventListener('click', (e) => { e.stopPropagation(); set(!pinned); });
        // Every new visit to the camera starts free.
        viewer.addEventListener('ar-status', (e) => { if (e.detail.status !== 'object-placed') set(false); });
        viewer.append(block, note, button);
    };
    const all = () => document.querySelectorAll('model-viewer[ar]').forEach(dress);
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', all); else all();
})();
