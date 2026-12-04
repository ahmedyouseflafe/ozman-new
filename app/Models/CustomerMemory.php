<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One thing Fulla remembers about a customer, from what they told her. They see and delete these on their account. */
class CustomerMemory extends Model
{
    /** What it is about: sizes, tastes, what to avoid (dislikes, food allergies), their usual, where they are, budget, household, other. */
    public const KINDS = ['size', 'taste', 'avoid', 'usual', 'place', 'budget', 'household', 'other'];

    public const MAX_PER_CUSTOMER = 40;

    protected $fillable = ['user_id', 'kind', 'fact'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function kindLabels(): array
    {
        return ['size' => __('المقاسات'), 'taste' => __('ذوقك'), 'avoid' => __('اللي ما بتحبه أو عندك حساسية منه'), 'usual' => __('طلبك المعتاد'),
            'place' => __('وين ساكن'), 'budget' => __('الميزانية'), 'household' => __('البيت والعيلة'), 'other' => __('غيره')];
    }
}
