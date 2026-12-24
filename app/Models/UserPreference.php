<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserPreference extends Model
{
    protected $table = 'user_preferences';

    protected $fillable = [
        'user_id',
        'name_format',
        'hoppie_usage',
        'email_feedback',
        'news_general',
        'ozbays_updates',
        'ozserver_updates',
        'ozpax_updates',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
