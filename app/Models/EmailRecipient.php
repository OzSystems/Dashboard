<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmailRecipient extends Model
{
    public const WAITING = 'waiting';

    public const SENT = 'sent';

    /** Suspended, unsubscribed or without an address by the time it came to them. */
    public const SKIPPED = 'skipped';

    public const FAILED = 'failed';

    protected $fillable = ['email_id', 'user_id', 'status'];

    public function email(): BelongsTo
    {
        return $this->belongsTo(Email::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
