<?php

namespace App\Notifications;

use App\Models\Auction;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/** Emails about an auction: outbid, won, lost, sold, unsold, cancelled, and a disputed deposit. */
class AuctionUpdate extends Notification
{
    public function __construct(public Auction $auction, public string $event) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /** [title, body] for the phone notification. */
    public static function short(Auction $auction, string $event): array
    {
        $title = (string) $auction->listing?->title;
        $price = Auction::money($auction->final_price ?? $auction->current_price ?? $auction->start_price);

        return match ($event) {
            'outbid' => [__('حدا زايد عليك 🔨'), __(':title صار :price. زايد قبل ما يسكّر المزاد.', ['title' => $title, 'price' => $price])],
            'won' => [__('ربحت المزاد 🎉'), __(':title بـ :price. البائع رح يتواصل معك.', ['title' => $title, 'price' => $price])],
            'lost' => [__('المزاد سكّر'), __(':title راح لغيرك. التأمين رجع لرصيدك.', ['title' => $title])],
            'sold' => [__('مزادك انباع 🎉'), __(':title بـ :price. تواصل مع المشتري.', ['title' => $title, 'price' => $price])],
            'unsold' => [__('مزادك سكّر بدون مزايدات'), __(':title: بتقدر تعرضه من جديد.', ['title' => $title])],
            'cancelled' => [__('المزاد انلغى'), __(':title: التأمين رجع لرصيدك.', ['title' => $title])],
            'disputed' => [__('البائع لغى طلب المزاد'), __(':title: الإدارة رح تراجع التأمين وتتواصل معك.', ['title' => $title])],
            default => [__('تحديث على المزاد'), $title],
        };
    }

    public function toMail(object $notifiable): MailMessage
    {
        [$subject, $line] = self::short($this->auction, $this->event);

        return (new MailMessage)
            ->subject($subject.' · '.Str::limit((string) $this->auction->listing?->title, 60))
            ->greeting(__('أهلًا :name', ['name' => Str::before(trim((string) $notifiable->name).' ', ' ')]))
            ->line($line)
            ->action(__('افتح المزاد'), $this->auction->listing?->url() ?? route('market.index'))
            ->salutation(__('فريق أوزمان'));
    }
}
