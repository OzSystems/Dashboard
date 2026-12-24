<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * A site that signs people in through OzSystems (OzBays, OzServer, OzPAX).
 */
class Site extends Model
{
    /** Receives every account. */
    public const MEMBERS_ALL = 'all';

    /** Receives only people who have signed in to the site. */
    public const MEMBERS_SIGNED_IN = 'signed_in';

    protected $fillable = ['key', 'name', 'members', 'enabled', 'client_id', 'last_synced_at', 'discord_role_id'];

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'last_synced_at' => 'datetime',
        ];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(SiteClient::class, 'client_id');
    }

    public function signedInUsers(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot('first_signed_in_at', 'last_signed_in_at');
    }

    /** The accounts this site may see. */
    public function accounts(): Builder
    {
        return User::query()->when(
            $this->members !== self::MEMBERS_ALL,
            fn (Builder $query) => $query->whereIn('id', $this->signedInUsers()->select('users.id')),
        );
    }

    /** @return bool whether this is the member's first sign-in to the site */
    public function recordSignIn(User $user): bool
    {
        $this->signedInUsers()->syncWithoutDetaching([$user->id]);

        $pivot = $this->signedInUsers()->newPivotQuery()->where('user_id', $user->id);
        $first = (clone $pivot)->whereNull('first_signed_in_at')->update(['first_signed_in_at' => now()]) > 0;
        $pivot->update(['last_signed_in_at' => now()]);

        return $first;
    }
}
