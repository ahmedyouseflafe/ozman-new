<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A moment in a chat worth learning from. Never tied to a customer. */
class FullaSignal extends Model
{
    public const UPDATED_AT = null;

    public const KINDS = ['found_after_miss', 'thumbs_up', 'thumbs_down', 'correction', 'gap'];

    protected $fillable = ['kind', 'text', 'detail', 'assistant_message_id', 'surface', 'processed_at'];

    protected $casts = ['processed_at' => 'datetime', 'created_at' => 'datetime'];
}
