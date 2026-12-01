<?php

namespace App\Services\Products;

use App\Models\Shop;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * The shop's photo studio: Photoroom takes the shop's own product photo and only changes what is around it
 * (a clean white or soft background, or a fitting scene for the kind of shop), with a soft shadow and better
 * light. The product itself stays the real one the customer will get; nothing is drawn in its place.
 */
class PhotoStudio
{
    public const STYLES = ['white', 'soft', 'scene'];

    /** Scenes per kind of shop, written for the image model (it reads English best). */
    private const SCENES = [
        'restaurant' => 'on a rustic wooden table in a warm, cozy restaurant, soft natural window light, shallow depth of field',
        'sweets' => 'on an elegant white marble counter of a pastry shop, soft warm light, shallow depth of field',
        'krembo' => 'on an elegant white marble counter of a pastry shop, soft warm light, shallow depth of field',
        'clothing' => 'in a bright, minimal fashion boutique with soft daylight and a clean light background',
        'shoes' => 'on a light concrete pedestal in a bright, minimal shoe store with soft daylight',
        'cosmetics' => 'on a clean pastel vanity surface with soft diffused light and subtle reflections',
        'electronics' => 'on a sleek modern desk with soft studio lighting and a clean dark gradient background',
        'furniture_appliances' => 'in a bright, modern living room with natural daylight',
    ];

    private const DEFAULT_SCENE = 'on a clean light surface in a minimal studio with soft natural light';

    public function configured(): bool
    {
        return filled(config('services.photoroom.key'));
    }

    /** Photoroom's free test mode: everything works, but the pictures come back watermarked. */
    public function sandbox(): bool
    {
        return str_starts_with((string) config('services.photoroom.key'), 'sandbox_');
    }

    public function dailyLimit(): int
    {
        return max(1, (int) config('services.photoroom.daily_limit', 30));
    }

    /** Counts one more photo for the shop today; false once today's photos are used up. */
    public function spend(Shop $shop): bool
    {
        $key = 'photo_studio:'.$shop->id.':'.today()->toDateString();
        if ((int) Cache::get($key, 0) >= $this->dailyLimit()) {
            return false;
        }
        Cache::add($key, 0, now()->endOfDay());
        Cache::increment($key);

        return true;
    }

    /** Hands a photo back that was counted but never made, so a failed try doesn't use up the shop's day. */
    public function refund(Shop $shop): void
    {
        $key = 'photo_studio:'.$shop->id.':'.today()->toDateString();
        if ((int) Cache::get($key, 0) > 0) {
            Cache::decrement($key);
        }
    }

    /** The photo (JPEG, PNG or WebP bytes) made over in the chosen style, as JPEG bytes. */
    public function enhance(string $photo, string $style, Shop $shop): string
    {
        if (! $this->configured()) {
            throw new RuntimeException('PHOTOROOM_API_KEY is not set.');
        }
        $fields = [
            'removeBackground' => 'true',
            'outputSize' => '1200x1200',
            'padding' => '0.12',
            'export.format' => 'jpeg',
        ];
        $fields += match ($style) {
            'scene' => [
                'background.prompt' => self::SCENES[$shop->catalog_type] ?? self::DEFAULT_SCENE,
                'background.seed' => '117879368',
                'lighting.mode' => 'ai.preserve-hue-and-saturation',
            ],
            'soft' => ['background.color' => 'F3F1EE', 'shadow.mode' => 'ai.soft', 'lighting.mode' => 'ai.preserve-hue-and-saturation'],
            default => ['background.color' => 'FFFFFF', 'shadow.mode' => 'ai.soft', 'lighting.mode' => 'ai.preserve-hue-and-saturation'],
        };

        $request = Http::withHeaders(['x-api-key' => (string) config('services.photoroom.key')])
            ->timeout(90)->attach('imageFile', $photo, 'product.'.$this->extension($photo));
        $response = $request->post('https://image-api.photoroom.com/v2/edit', $fields);

        if ($response->failed()) {
            throw new RuntimeException('Photoroom answered '.$response->status().': '.mb_substr((string) ($response->json('error.message') ?? $response->json('message') ?? $response->body()), 0, 300));
        }
        $body = $response->body();
        if ($body === '' || ! str_starts_with((string) $response->header('Content-Type'), 'image/')) {
            throw new RuntimeException('Photoroom returned no picture.');
        }

        return $body;
    }

    /** Only the picture kinds Photoroom reads (a GIF or anything else is turned away before it costs a call). */
    public static function readable(string $photo): bool
    {
        return in_array(self::kind($photo), ['jpg', 'png', 'webp'], true);
    }

    private function extension(string $photo): string
    {
        return self::kind($photo) ?? 'jpg';
    }

    private static function kind(string $photo): ?string
    {
        return match (true) {
            str_starts_with($photo, "\xFF\xD8\xFF") => 'jpg',
            str_starts_with($photo, "\x89PNG") => 'png',
            str_starts_with($photo, 'RIFF') && substr($photo, 8, 4) === 'WEBP' => 'webp',
            default => null,
        };
    }
}
