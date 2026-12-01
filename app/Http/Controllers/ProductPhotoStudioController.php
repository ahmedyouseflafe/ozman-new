<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use App\Services\Products\PhotoStudio;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/**
 * "Make my photo better" for a product, from the dashboard and the merchant app. It sends back the new picture
 * only: nothing is saved until the shop puts it in the product form and saves, so they can always keep the old one.
 */
class ProductPhotoStudioController extends Controller
{
    public function __construct(private PhotoStudio $studio) {}

    /** The dashboard: the shop comes from the product being edited, or from the shop picked on a new product. */
    public function web(Request $request): Response
    {
        $request->validate(['shop_id' => ['nullable', 'integer'], 'product_id' => ['nullable', 'integer']]);
        $product = $request->filled('product_id') ? Product::find($request->integer('product_id')) : null;
        $shop = Shop::find($product?->shop_id ?? $request->integer('shop_id'));
        abort_unless($shop, 422, 'اختار المتجر أولاً.');

        return $this->make($request, $shop);
    }

    /** The merchant app. */
    public function app(Request $request, Shop $shop): Response
    {
        return $this->make($request, $shop);
    }

    private function make(Request $request, Shop $shop): Response
    {
        $this->authorizeShop($request->user(), $shop);
        $data = $request->validate([
            'style' => ['nullable', Rule::in(PhotoStudio::STYLES)],
            'image' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:15360'],
            'product_id' => ['nullable', 'integer', Rule::exists('products', 'id')->where('shop_id', $shop->id)],
        ]);
        if (! $this->studio->configured()) {
            return $this->fail('تحسين الصور مش مفعّل لسا.', 503);
        }

        $photo = $request->hasFile('image') ? (string) file_get_contents($request->file('image')->getRealPath())
            : (isset($data['product_id']) ? $this->currentPhoto(Product::find($data['product_id'])) : null);
        if (! $photo) {
            return $this->fail('اختار صورة المنتج أولاً.', 422);
        }
        if (! PhotoStudio::readable($photo)) {
            return $this->fail('الصورة لازم تكون JPG أو PNG أو WebP.', 422);
        }
        if (! $this->studio->spend($shop)) {
            return $this->fail('خلصت صور اليوم ('.$this->studio->dailyLimit().' صورة). بترجع بكرة 🙏', 429);
        }

        try {
            $picture = $this->studio->enhance($photo, $data['style'] ?? 'white', $shop);
        } catch (\RuntimeException $e) {
            $this->studio->refund($shop);
            report($e);

            return $this->fail('ما قدرنا نحسّن الصورة هلقيت، جرّب كمان شوي.', 503);
        }

        return response($picture, 200, [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'no-store',
            // Photoroom's free test mode stamps its mark on the picture; the screens say why.
            'X-Photo-Watermark' => $this->studio->sandbox() ? '1' : '0',
        ]);
    }

    /** The product's saved main photo, read only from the site's own public uploads. */
    private function currentPhoto(?Product $product): ?string
    {
        $path = (string) $product?->main_image;
        if ($path === '' || str_contains($path, '..') || ! str_starts_with($path, 'storage/')) {
            return null;
        }
        $disk = Storage::disk('public');

        return $disk->exists(substr($path, 8)) ? $disk->get(substr($path, 8)) : null;
    }

    /** Owners and admins always; staff when they may add or edit products. */
    private function authorizeShop(?User $user, Shop $shop): void
    {
        abort_unless($user && ($user->isSuperAdmin() || in_array($shop->id, $user->accessibleShopIds(), true)), 403);
        abort_unless($user->isSuperAdmin() || $user->canAccessAnyRoute(['products.create', 'products.edit']), 403, 'حسابك ما إله صلاحية على المنتجات.');
    }

    private function fail(string $message, int $status): JsonResponse
    {
        return response()->json(['message' => $message], $status);
    }
}
