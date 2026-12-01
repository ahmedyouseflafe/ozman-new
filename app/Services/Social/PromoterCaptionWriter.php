<?php

namespace App\Services\Social;

use App\Models\Product;
use App\Models\PromoterProfile;
use App\Models\Shop;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * The promoter's writing helper: Claude looks at the photo the promoter is about to post (when there is one), the
 * shop they're talking about (its real products and offers) and their idea, and writes the post in their voice.
 */
class PromoterCaptionWriter
{
    private const LANGUAGES = ['ar' => 'Arabic, in a friendly Palestinian/Levantine dialect', 'he' => 'Hebrew', 'en' => 'English'];

    /** Claude takes pictures up to 5 MB; a bigger photo is described from the idea alone. */
    private const IMAGE_LIMIT = 4_800_000;

    public function configured(): bool
    {
        return filled(config('services.anthropic.key'));
    }

    public function write(PromoterProfile $profile, string $kind, string $language, ?Shop $shop, ?string $idea, ?UploadedFile $image): string
    {
        if (! $this->configured()) {
            throw new RuntimeException('ANTHROPIC_API_KEY is not set.');
        }
        $lang = self::LANGUAGES[$language] ?? self::LANGUAGES['ar'];
        $facts = array_filter([
            'Creator page name' => $profile->display_name,
            'Creator bio' => $profile->bio ? mb_substr($profile->bio, 0, 300) : null,
            'Shop the post is about' => $shop?->name,
            'Shop products (real names and prices)' => $shop ? $this->products($shop) : null,
            'Creator idea' => filled($idea) ? mb_substr((string) $idea, 0, 500) : null,
        ]);

        $content = [];
        if ($image && $image->getSize() <= self::IMAGE_LIMIT && in_array($image->getMimeType(), ['image/jpeg', 'image/png', 'image/webp'], true)) {
            $content[] = ['type' => 'image', 'source' => ['type' => 'base64', 'media_type' => $image->getMimeType(),
                'data' => base64_encode((string) file_get_contents($image->getRealPath()))]];
        }
        $content[] = ['type' => 'text', 'text' => 'Write the '.($kind === 'story' ? 'story text (one or two very short lines)' : 'post caption')
            ." in {$lang}.".($content ? ' The photo above is what the creator is posting: describe what is really in it.' : '')
            ."\n".collect($facts)->map(fn ($v, $k) => "{$k}: {$v}")->implode("\n")];

        $payload = [
            'model' => config('services.anthropic.model'),
            'max_tokens' => 4000,
            'output_config' => ['effort' => 'low'],
            'system' => 'You write posts for a local content creator (a "promoter") on Ozman, a marketplace app of local shops. '
                .'Write in the first person, as the creator talking to their followers: warm, natural and excited, like a friend '
                .'recommending a place they tried. Use only the facts given and what is really visible in the photo; never invent '
                .'prices, offers, opening hours or claims. If a shop is given, name it and invite followers to visit it on Ozman. '
                .'Post: 2-4 short lines, a few fitting emojis, then 3-6 relevant hashtags on the last line. Story: 1-2 very short '
                .'lines and at most one hashtag. No links. Reply with the text only.',
            'messages' => [['role' => 'user', 'content' => $content]],
        ];

        $response = $this->send($payload);
        if ($response->status() === 400 && str_contains((string) $response->body(), 'output_config')) {
            unset($payload['output_config']);
            $response = $this->send($payload);
        }
        if ($response->failed()) {
            throw new RuntimeException((string) ($response->json('error.message') ?: 'Claude request failed ('.$response->status().')'));
        }
        $text = trim((string) collect($response->json('content', []))->where('type', 'text')->pluck('text')->implode("\n"));
        if ($text === '') {
            throw new RuntimeException('Claude returned no text.');
        }

        return mb_substr($text, 0, 2000);
    }

    /** A few of the shop's real products, offers first, so the post names real things at real prices. */
    private function products(Shop $shop): ?string
    {
        $items = Product::query()->where('shop_id', $shop->id)->where('is_active', true)
            ->orderByRaw('CASE WHEN discount_price > 0 AND discount_price < price THEN 0 ELSE 1 END')->latest('id')->limit(5)->get()
            ->map(function (Product $product) {
                $offer = (float) $product->discount_price > 0 && (float) $product->discount_price < (float) $product->price;

                return $product->localized('name').' '.number_format((float) ($offer ? $product->discount_price : $product->price), 2).'₪'
                    .($offer ? ' (offer, was '.number_format((float) $product->price, 2).'₪)' : '');
            });

        return $items->isEmpty() ? null : $items->implode('; ');
    }

    private function send(array $payload)
    {
        return Http::withHeaders([
            'x-api-key' => config('services.anthropic.key'),
            'anthropic-version' => '2023-06-01',
        ])->acceptJson()->timeout(60)->post('https://api.anthropic.com/v1/messages', $payload);
    }
}
