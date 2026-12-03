{{-- The photo studio: the shop's own product photo, made over (clean background, soft shadow, better light).
     Shown only once the service has its key, so shops never see a button that can't work. --}}
@if (app(\App\Services\Products\PhotoStudio::class)->configured())
<div class="photo-studio" data-photo-studio="{{ route('products.photo-studio') }}" @isset($product) data-product-id="{{ $product->id }}" data-current="{{ $product->main_image ? asset($product->main_image) : '' }}" @endisset>
    <div class="photo-studio-head">
        <span class="card-icon"><i class="ti ti-sparkles"></i></span>
        <div>
            <strong>حسّن الصورة الرئيسية بالذكاء الاصطناعي</strong>
            <small>بنفس المنتج الحقيقي، بس بخلفية مرتبة وظل وإضاءة أحلى. ما بيتغيّر إشي إلا لما تعتمدها وتحفظ.</small>
        </div>
    </div>
    <div class="photo-studio-styles" role="radiogroup" aria-label="شكل الخلفية">
        <label><input type="radio" name="photo_studio_style" value="white" checked> خلفية بيضاء</label>
        <label><input type="radio" name="photo_studio_style" value="soft"> خلفية فاتحة</label>
        <label><input type="radio" name="photo_studio_style" value="scene"> خلفية على ذوق المحل</label>
    </div>
    <button type="button" class="btn btn-primary" data-photo-studio-go><i class="ti ti-wand"></i> حسّن الصورة</button>
    <p class="photo-studio-status" role="status" aria-live="polite"></p>
    <div class="photo-studio-compare" hidden>
        <figure><img data-before alt="الصورة الحالية"><figcaption>قبل</figcaption></figure>
        <figure><img data-after alt="الصورة بعد التحسين"><figcaption>بعد</figcaption></figure>
    </div>
    <div class="photo-studio-actions" hidden>
        <button type="button" class="btn btn-primary" data-photo-studio-use><i class="ti ti-check"></i> اعتمد الصورة الجديدة</button>
        <button type="button" class="btn" data-photo-studio-keep>خليني على القديمة</button>
    </div>
</div>
@once
<style>
.photo-studio{margin-top:14px;padding:14px;border:1px dashed rgba(127,127,127,.45);border-radius:14px;display:grid;gap:10px}
.photo-studio-head{display:flex;gap:10px;align-items:flex-start}.photo-studio-head small{display:block;opacity:.75;margin-top:2px}
.photo-studio-styles{display:flex;flex-wrap:wrap;gap:8px}.photo-studio-styles label{display:inline-flex;gap:6px;align-items:center;padding:6px 10px;border:1px solid rgba(127,127,127,.35);border-radius:999px;cursor:pointer;font-size:13px}
.photo-studio-styles label:has(input:checked){border-color:#06b6d4;background:rgba(6,182,212,.12)}
.photo-studio [data-photo-studio-go]{justify-self:start}.photo-studio button:disabled{opacity:.6;cursor:wait}
.photo-studio-status{margin:0;font-size:13px;min-height:1em}
.photo-studio-compare{display:grid;grid-template-columns:1fr 1fr;gap:10px}.photo-studio-compare figure{margin:0;text-align:center}
.photo-studio-compare img{width:100%;aspect-ratio:1;object-fit:contain;background:#f5f5f5;border-radius:10px}.photo-studio-compare figcaption{font-size:12px;opacity:.75;margin-top:4px}
.photo-studio-actions{display:flex;gap:8px;flex-wrap:wrap}
</style>
<script>
document.addEventListener('DOMContentLoaded', () => document.querySelectorAll('[data-photo-studio]').forEach(box => {
    const form = box.closest('form');
    const input = form?.querySelector('input[type=file][name=main_image]');
    if (!form || !input) return;
    const go = box.querySelector('[data-photo-studio-go]'), status = box.querySelector('.photo-studio-status');
    const compare = box.querySelector('.photo-studio-compare'), actions = box.querySelector('.photo-studio-actions');
    const before = box.querySelector('[data-before]'), after = box.querySelector('[data-after]');
    let result = null, urls = [], applying = false;
    const reset = () => { urls.forEach(URL.revokeObjectURL); urls = []; result = null; compare.hidden = true; actions.hidden = true; };
    input.addEventListener('change', () => { if (!applying) { reset(); status.textContent = ''; } });
    go.addEventListener('click', async () => {
        const chosen = input.files?.[0];
        const body = new FormData();
        body.set('_token', form.querySelector('input[name=_token]')?.value || '');
        body.set('style', box.querySelector('input[name=photo_studio_style]:checked')?.value || 'white');
        if (chosen) {
            if (!/^image\/(jpeg|png|webp)$/.test(chosen.type)) { status.textContent = 'الصورة لازم تكون JPG أو PNG أو WebP.'; return; }
            body.set('image', chosen, chosen.name);
        } else if (box.dataset.productId && box.dataset.current) {
            body.set('product_id', box.dataset.productId);
        } else { status.textContent = 'اختار صورة المنتج الرئيسية أولاً، وبعدين اضغط حسّن.'; return; }
        const shop = form.querySelector('[name=shop_id]')?.value;
        if (shop) body.set('shop_id', shop);
        reset(); go.disabled = true; status.textContent = 'عم نحسّن الصورة… (بتاخد كم ثانية)';
        try {
            const response = await fetch(box.dataset.photoStudio, {method: 'POST', body, headers: {Accept: 'application/json'}, credentials: 'same-origin'});
            if (!response.ok || !(response.headers.get('Content-Type') || '').startsWith('image/')) {
                let message = '';
                try { message = (await response.json()).message || ''; } catch (_) {}
                status.textContent = response.status === 419 ? 'انتهت الجلسة. حدّث الصفحة.' : message || 'ما قدرنا نحسّن الصورة هلقيت، جرّب كمان شوي.';
                return;
            }
            result = await response.blob();
            const beforeUrl = chosen ? URL.createObjectURL(chosen) : box.dataset.current;
            if (chosen) urls.push(beforeUrl);
            const afterUrl = URL.createObjectURL(result); urls.push(afterUrl);
            before.src = beforeUrl; after.src = afterUrl; compare.hidden = false; actions.hidden = false;
            status.textContent = response.headers.get('X-Photo-Watermark') === '1'
                ? 'جاهزة ✨ (عليها علامة مائية لأن الخدمة لسا بالنسخة التجريبية)' : 'جاهزة ✨ قارن واختار.';
        } catch (_) {
            status.textContent = 'انقطع الاتصال، جرّب كمان مرة.';
        } finally { go.disabled = false; }
    });
    box.querySelector('[data-photo-studio-use]').addEventListener('click', () => {
        if (!result) return;
        const transfer = new DataTransfer();
        transfer.items.add(new File([result], 'product-studio.jpg', {type: 'image/jpeg'}));
        applying = true; input.files = transfer.files; input.dispatchEvent(new Event('change', {bubbles: true})); applying = false;
        actions.hidden = true;
        status.textContent = 'تمام ✅ الصورة الجديدة جاهزة. اضغط حفظ عشان تنحفظ للمنتج.';
    });
    box.querySelector('[data-photo-studio-keep]').addEventListener('click', () => { reset(); status.textContent = 'خلّيناها على القديمة.'; });
}));
</script>
@endonce
@endif
