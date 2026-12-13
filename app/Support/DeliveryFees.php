<?php

namespace App\Support;

use App\Models\Shop;

/** What a shop charges for delivery (config/delivery_fees.php): one price in its own town, another anywhere else. */
class DeliveryFees
{
    public const ZONES = ['local', 'far'];

    /** @return array{town: string, local: float, far: float}|null null when the shop delivers at no charge */
    public static function for(Shop $shop, ?string $locale = null): ?array
    {
        $fees = config('delivery_fees.'.$shop->slug);
        if (! is_array($fees) || ! isset($fees['local'], $fees['far'])) {
            return null;
        }
        $locale ??= app()->getLocale();
        $town = is_array($fees['town'] ?? null) ? ($fees['town'][$locale] ?? $fees['town']['ar'] ?? reset($fees['town'])) : (string) ($fees['town'] ?? $shop->city);

        return ['town' => (string) $town, 'local' => (float) $fees['local'], 'far' => (float) $fees['far']];
    }

    /**
     * The zone when the customer was not asked (an app that doesn't know about zones yet): the shop's town when
     * the written address names it, in any of its spellings; anywhere else otherwise.
     */
    public static function zoneFromAddress(Shop $shop, ?string $address): string
    {
        $names = (array) (config('delivery_fees.'.$shop->slug.'.town') ?? []);
        $plain = fn (string $text) => preg_replace('/^ال/u', '', str_replace(['أ', 'إ', 'آ', ' ', '-'], ['ا', 'ا', 'ا', '', ''], mb_strtolower(trim($text))));
        $address = $plain((string) $address);
        foreach ($names as $name) {
            if ($address !== '' && str_contains($address, $plain((string) $name))) {
                return 'local';
            }
        }

        return 'far';
    }

    /** How the zone reads, e.g. "داخل المغار". */
    public static function label(Shop $shop, ?string $zone, ?string $locale = null): ?string
    {
        $fees = self::for($shop, $locale);
        if (! $fees || ! in_array($zone, self::ZONES, true)) {
            return null;
        }
        $locale ??= app()->getLocale();

        return match ($locale) {
            'he' => ($zone === 'local' ? 'בתוך ' : 'מחוץ ל').$fees['town'],
            'en' => ($zone === 'local' ? 'Inside ' : 'Outside ').$fees['town'],
            default => ($zone === 'local' ? 'داخل ' : 'خارج ').$fees['town'],
        };
    }
}
