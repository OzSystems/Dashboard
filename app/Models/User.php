<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Spatie\Permission\Traits\HasRoles;

/**
 * An OzSystems account. The id is the member's VATSIM CID. Name and email are refreshed from VATSIM Connect on
 * every login; everything else is managed here and shared with OzBays, OzServer and OzPAX.
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable;

    /** Role every new account starts with. */
    public const DEFAULT_ROLE = 'VATSIM Member';

    /** Always has every attribute. */
    public const LEAD_ROLE = 'Lead Developer';

    /** Roles the sites refer to by name, so they cannot be renamed or deleted. */
    public const BUILT_IN_ROLES = [self::LEAD_ROLE, 'Developer', self::DEFAULT_ROLE];

    /**
     * The id is the VATSIM CID, not an auto-increment. Without this, creating a user overwrites the id with the
     * database's last insert id (0), so the created() hook below makes preferences for user 0 and the login fails.
     */
    public $incrementing = false;

    protected $fillable = [
        'id',
        'fname',
        'lname',
        'email',
        'gdpr_subscribed_emails',
        'deleted',
        'init',
        'display_cid_only',
        'discord_user_id',
        'discord_username',
        'discord_member',
        'discord_avatar',
        'last_seen',
    ];

    /** New accounts start with emails turned on, as the database does. */
    protected $attributes = [
        'gdpr_subscribed_emails' => 1,
    ];

    protected $hidden = [
        'remember_token',
        'discord_access_token',
        'discord_refresh_token',
    ];

    protected function casts(): array
    {
        return [
            'gdpr_subscribed_emails' => 'boolean',
            'deleted' => 'boolean',
            'display_cid_only' => 'boolean',
            'discord_member' => 'boolean',
            'discord_access_token' => 'encrypted',
            'discord_refresh_token' => 'encrypted',
            'discord_token_expires_at' => 'datetime',
            'last_seen' => 'datetime',
            'suspended_at' => 'datetime',
            'sessions_valid_from' => 'datetime',
            'welcomed_at' => 'datetime',
            'vatsim_registered_at' => 'datetime',
            'vatsim_rating_changed_at' => 'datetime',
            'vatsim_checked_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::created(function (User $user) {
            $user->userPreferences()->create();

            if (Role::where('name', self::DEFAULT_ROLE)->exists()) {
                $user->assignRole(self::DEFAULT_ROLE);
            }
        });
    }

    /**
     * The member's name as they have chosen to show it (preferences.name_format):
     * 0 = CID only, 1 = first name, 2 = first name + last initial, 3 = full name.
     *
     * $format: 'FLC' = name with CID, 'FL' = name only, 'F' = first name only.
     */
    public function fullName(string $format): ?string
    {
        $nameFormat = (int) $this->getUserPreferencesOrCreate()->name_format;

        if ($nameFormat === 0) {
            return (string) $this->id;
        }

        $name = match ($format === 'F' ? 1 : $nameFormat) {
            1 => $this->fname,
            2 => $this->fname.' '.mb_substr((string) $this->lname, 0, 1),
            3 => $this->fname.' '.$this->lname,
            default => null,
        };

        if ($name === null) {
            return null;
        }

        return $format === 'FLC' ? $name.' - '.$this->id : $name;
    }

    /** Discord profile picture, falling back to Discord's default avatar for linked users without one. */
    public function discordAvatarUrl(): ?string
    {
        if ($this->discord_avatar) {
            return $this->discord_avatar;
        }

        if ($this->discord_user_id) {
            return 'https://cdn.discordapp.com/embed/avatars/'.(((int) $this->discord_user_id >> 22) % 6).'.png';
        }

        return null;
    }

    public function initials(): string
    {
        $initials = mb_strtoupper(mb_substr((string) $this->fname, 0, 1).mb_substr((string) $this->lname, 0, 1));

        return $initials !== '' ? $initials : '?';
    }

    /**
     * A VATSIM rating to show, such as "S3 (Senior Student)", or null if VATSIM has not been asked yet.
     *
     * $type: 'rating', 'pilot_rating' or 'military_rating'.
     */
    public function vatsimRating(string $type): ?string
    {
        $rating = $this->{"vatsim_{$type}"};

        if ($rating === null) {
            return null;
        }

        $names = config("vatsim.{$type}s")[$rating] ?? null;

        return $names ? "{$names[0]} ({$names[1]})" : "Rating {$rating}";
    }

    /** The badge style for vatsimRating(), in the colour of its Discord role, or grey if it has none. */
    public function vatsimRatingBadge(string $type): string
    {
        $colour = config("vatsim.{$type}s")[$this->{"vatsim_{$type}"}][2] ?? null;

        return $colour ? "badge-rating-{$colour}" : 'badge-muted';
    }

    /** Whether they have yet to click "I understand" on the welcome popup. */
    public function needsWelcome(): bool
    {
        return $this->welcomed_at === null;
    }

    public function hasDiscord(): bool
    {
        return $this->discord_user_id !== null;
    }

    /**
     * Whether OzSystems keeps the member's Discord sign-in, so the role sync can tell if they take it away. Members
     * who linked before it was kept have none until they next link or sign in with Discord.
     */
    public function hasStoredDiscordAuthorization(): bool
    {
        return $this->discord_user_id !== null && $this->discord_refresh_token !== null;
    }

    /** @param array{access_token: string, refresh_token?: string, expires_in?: int} $tokens from Discord's token endpoint */
    public function rememberDiscordAuthorization(array $tokens): void
    {
        $this->forceFill([
            'discord_access_token' => $tokens['access_token'],
            'discord_refresh_token' => $tokens['refresh_token'] ?? null,
            'discord_token_expires_at' => now()->addSeconds((int) ($tokens['expires_in'] ?? 604800)),
        ]);
    }

    /** Unlinks Discord: the account, the server membership flag and the kept sign-in. Not saved. */
    public function forgetDiscord(): void
    {
        $this->forceFill([
            'discord_user_id' => null,
            'discord_username' => null,
            'discord_avatar' => null,
            'discord_member' => false,
            'discord_access_token' => null,
            'discord_refresh_token' => null,
            'discord_token_expires_at' => null,
        ]);
    }

    public function userPreferences(): HasOne
    {
        return $this->hasOne(UserPreference::class, 'user_id', 'id');
    }

    /** The sites this member has signed in to. */
    public function sites(): BelongsToMany
    {
        return $this->belongsToMany(Site::class)->withPivot('first_signed_in_at', 'last_signed_in_at');
    }

    public function getUserPreferencesOrCreate(): UserPreference
    {
        if ($this->relationLoaded('userPreferences') && $this->userPreferences) {
            return $this->userPreferences;
        }

        $preferences = $this->userPreferences()->firstOrCreate(['user_id' => $this->id]);
        $this->setRelation('userPreferences', $preferences);

        return $preferences;
    }

    /** @return Collection<int, Role> most senior first */
    public function sortedRoles(): Collection
    {
        return $this->roles->sortBy([['position', 'asc'], ['id', 'asc']])->values();
    }

    public function isActive(): bool
    {
        return ! $this->deleted && $this->suspended_at === null;
    }

    public function isLeadDeveloper(): bool
    {
        return $this->hasRole(self::LEAD_ROLE);
    }

    /** Nobody can hand out or edit a role that is more powerful than they are. */
    public function canManageRole(Role $role): bool
    {
        if ($role->name === self::LEAD_ROLE) {
            return $this->isLeadDeveloper();
        }

        return $role->permissions->every(fn ($permission) => $this->can($permission->name))
            && $this->holdsInDivisions($role->permissions->pluck('name')->all(), $role->divisions ?? []);
    }

    /**
     * Attributes that are limited by division, by the division they count in. Worked out one role at a time: a PAC
     * Maintainer who is also a US Contributor is only a Maintainer in PAC.
     *
     * @return array<string, array<int, string>>
     */
    public function divisionAttributes(string $site): array
    {
        $limited = config("ozsystems.division_attributes.{$site}", []);

        return collect(config('ozsystems.divisions'))->map(fn (string $name, string $division) => $this->isLeadDeveloper()
            ? collect($limited)->sort()->values()->all()
            : $this->roles->filter(fn (Role $role) => in_array($division, $role->divisions ?? [], true))
                ->flatMap(fn (Role $role) => $role->permissions->pluck('name'))
                ->intersect($limited)->unique()->sort()->values()->all()
        )->filter()->all();
    }

    /**
     * Whether they have every one of these attributes that is limited by division, in every one of these divisions.
     *
     * @param  array<int, string>  $attributes
     * @param  array<int, string>  $divisions
     */
    public function holdsInDivisions(array $attributes, array $divisions): bool
    {
        foreach (config('ozsystems.division_attributes') as $site => $limited) {
            $held = $this->divisionAttributes($site);

            foreach ($divisions as $division) {
                if (array_diff(array_intersect($attributes, $limited), $held[$division] ?? []) !== []) {
                    return false;
                }
            }
        }

        return true;
    }

    /** The member's most senior role (the order is set on the Roles page), giving them the default role if they have none. */
    public function highestRole(): ?Role
    {
        if ($this->roles->isEmpty() && Role::where('name', self::DEFAULT_ROLE)->exists()) {
            $this->assignRole(self::DEFAULT_ROLE);
            $this->load('roles');
        }

        return $this->sortedRoles()->first();
    }
}
