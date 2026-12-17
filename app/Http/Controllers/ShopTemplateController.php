<?php

namespace App\Http\Controllers;

use App\Models\Shop;
use App\Support\ShopTemplates;
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** "شكل المحل": the shop picks the look of its public page from the looks made for its kind of shop. */
class ShopTemplateController extends Controller
{
    public function index(Shop $shop): View
    {
        $this->authorizeShopAccess($shop);

        return view('admin.shop_templates.index', [
            'shop' => $shop,
            'templates' => ShopTemplates::for($shop),
            'current' => ShopTemplates::active($shop),
            'options' => ShopTemplates::options($shop, ShopTemplates::active($shop)),
            'look' => ShopTemplates::look($shop),
            'heroLimitMb' => (int) floor(ShopTemplates::heroLimitKb() / 1024),
            'saved' => (array) $shop->template_options,
            'products' => $shop->products()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'main_image']),
            'films' => ShopTemplates::films($shop, ShopTemplates::active($shop)),
        ]);
    }

    public function update(Request $request, Shop $shop): RedirectResponse
    {
        $this->authorizeShopAccess($shop);
        $templates = ShopTemplates::for($shop);
        abort_if($templates === [], 404);

        $data = $request->validate(['template' => ['required', 'string', Rule::in(array_keys($templates))]]);
        // The first look is the default: it is stored as "nothing picked", so a shop that never chose keeps following it.
        $shop->update(['template' => $data['template'] === ShopTemplates::default($shop) ? null : $data['template']]);

        return redirect()->route('shop-templates.index', $shop)
            ->with('status', __('صار شكل صفحتك: :name', ['name' => __($templates[$data['template']]['name'])]));
    }

    /** The shop's own touches for the look it wears: its colour, its front picture or video, its welcome words, its chosen meals. */
    public function options(Request $request, Shop $shop): RedirectResponse
    {
        $this->authorizeShopAccess($shop);
        $allowed = ShopTemplates::options($shop, ShopTemplates::active($shop));
        abort_if($allowed === [], 404);

        $data = $request->validate([
            'title' => ['nullable', 'string', 'max:60'],
            'tagline' => ['nullable', 'string', 'max:180'],
            'accent' => ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'accent_default' => ['nullable', 'boolean'],
            'title_he' => ['nullable', 'string', 'max:60'], 'title_en' => ['nullable', 'string', 'max:60'],
            'tagline_he' => ['nullable', 'string', 'max:180'], 'tagline_en' => ['nullable', 'string', 'max:180'],
            'hero' => ['nullable', 'file', 'max:'.ShopTemplates::heroLimitKb(), 'mimes:jpg,jpeg,png,webp,mp4,webm'],
            'hero_remove' => ['nullable', 'boolean'],
            'featured' => ['nullable', 'array', 'max:'.(int) (ShopTemplates::for($shop)[ShopTemplates::active($shop)]['showcase'] ?? 4)],
            'featured.*' => ['integer', Rule::exists('products', 'id')->where('shop_id', $shop->id)],
            'film_key' => ['nullable', 'string', Rule::in([...array_keys(ShopTemplates::films($shop, ShopTemplates::active($shop))), 'none'])],
            'film_lines' => ['nullable', 'array', 'max:8'],
            'film_lines.*' => ['array:ar,he,en'],
            'film_lines.*.*' => ['nullable', 'string', 'max:60'],
        ], [
            'hero.max' => __('الصورة أو الفيديو أكبر من :max ميغا.', ['max' => (int) floor(ShopTemplates::heroLimitKb() / 1024)]),
            'hero.uploaded' => __('الصورة أو الفيديو أكبر من :max ميغا.', ['max' => (int) floor(ShopTemplates::heroLimitKb() / 1024)]),
            'hero.mimes' => __('ارفع صورة (JPG, PNG, WebP) أو فيديو (MP4, WebM).'),
            'featured.max' => __('اختار لحد :max وجبات للواجهة.'),
        ]);

        $options = (array) $shop->template_options;
        $set = function (string $key, mixed $value) use (&$options, &$allowed) {
            if (! in_array($key, $allowed, true)) {
                return;
            }
            if ($value === null || $value === '' || $value === []) {
                unset($options[$key]);
            } else {
                $options[$key] = $value;
            }
        };
        $set('title', trim((string) ($data['title'] ?? '')));
        $set('tagline', trim((string) ($data['tagline'] ?? '')));
        foreach (['he', 'en'] as $language) {
            // Stored beside the main words, under the same permission as them.
            if (in_array('title', $allowed, true)) { $allowed[] = 'title_'.$language; }
            if (in_array('tagline', $allowed, true)) { $allowed[] = 'tagline_'.$language; }
            $set('title_'.$language, trim((string) ($data['title_'.$language] ?? '')));
            $set('tagline_'.$language, trim((string) ($data['tagline_'.$language] ?? '')));
        }
        // The look's own colour is stored as "none picked", so the shop keeps following the look if it changes.
        $accent = strtolower((string) ($data['accent'] ?? ''));
        $set('accent', $accent === strtolower((string) (ShopTemplates::for($shop)[ShopTemplates::active($shop)]['accent'] ?? '')) ? null : $accent);
        $set('featured', array_values(array_unique(array_map('intval', $data['featured'] ?? []))));

        // The opening film: which one (or none), and the shop's own headlines over it. The look's own film with the
        // film's own words is stored as "nothing picked", so the shop keeps following the look if its film changes.
        if (in_array('film', $allowed, true) && $request->has('film_key')) {
            $films = ShopTemplates::films($shop, ShopTemplates::active($shop));
            $key = (string) $data['film_key'];
            $kept = (array) ($options['film']['headlines'] ?? []);
            if (isset($films[$key])) {
                $lines = [];
                foreach (array_keys($films[$key]['headlines']) as $i) {
                    $mine = array_filter(array_map(fn ($text) => trim((string) $text), (array) ($data['film_lines'][$i] ?? [])), fn ($text) => $text !== '');
                    if ($mine) {
                        $lines[$i] = $mine;
                    }
                }
                $kept = array_filter([$key => $lines] + $kept);
            }
            $film = array_filter(['key' => $key === array_key_first($films) ? null : $key, 'headlines' => $kept]);
            if ($film) {
                $options['film'] = $film;
            } else {
                unset($options['film']);
            }
        }

        if (in_array('hero', $allowed, true)) {
            $old = $options['hero']['src'] ?? null;
            if ($request->hasFile('hero')) {
                $file = $request->file('hero');
                $path = $file->store("shops/{$shop->id}/template", 'public');
                $options['hero'] = ['type' => str_starts_with((string) $file->getMimeType(), 'video/') ? 'video' : 'image', 'src' => 'storage/'.$path];
            } elseif ($request->boolean('hero_remove')) {
                unset($options['hero']);
            }
            // The file that is no longer shown is not kept (only one this page put there itself).
            if ($old && $old !== ($options['hero']['src'] ?? null) && str_starts_with($old, "storage/shops/{$shop->id}/template/")) {
                Storage::disk('public')->delete(substr($old, strlen('storage/')));
            }
        }

        $shop->update(['template_options' => $options ?: null]);

        return redirect()->route('shop-templates.index', $shop)->with('status', __('انحفظت لمساتك على الشكل.'));
    }
}
