<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;

/** Something Fulla learned: a synonym for search, a rule for how she answers, or an answer to a common question. */
class FullaLesson extends Model
{
    public const CACHE_KEY = 'fulla:lessons:active';

    protected $fillable = ['kind', 'trigger', 'body', 'status', 'source', 'seen', 'why', 'decided_by', 'decided_at'];

    protected $casts = ['decided_at' => 'datetime', 'seen' => 'integer'];

    protected static function booted(): void
    {
        // What she uses is cached; any change to a lesson takes effect on her next reply.
        static::saved(fn () => Cache::forget(self::CACHE_KEY));
        static::deleted(fn () => Cache::forget(self::CACHE_KEY));
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /** @return array{synonym: array<int, array{trigger: string, body: string}>, rule: array<int, string>, faq: array<int, array{q: string, a: string}>} */
    public static function active(): array
    {
        return Cache::remember(self::CACHE_KEY, 600, function () {
            $rows = self::where('status', 'active')->latest('updated_at')->get(['kind', 'trigger', 'body']);

            return [
                'synonym' => $rows->where('kind', 'synonym')->take(300)->map(fn ($l) => ['trigger' => (string) $l->trigger, 'body' => (string) $l->body])->values()->all(),
                'rule' => $rows->where('kind', 'rule')->take(25)->pluck('body')->filter()->values()->all(),
                'faq' => $rows->where('kind', 'faq')->filter(fn ($l) => filled($l->trigger) && filled($l->body))->take(25)
                    ->map(fn ($l) => ['q' => (string) $l->trigger, 'a' => (string) $l->body])->values()->all(),
            ];
        });
    }
}
