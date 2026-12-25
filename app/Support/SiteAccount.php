<?php

namespace App\Support;

use App\Models\Site;
use App\Models\User;
use Illuminate\Support\Collection;
use Spatie\Permission\Models\Permission;

/**
 * An account as a site sees it: names as the member chose to show them, roles, and only that site's own attributes
 * and settings. Never includes their email or real name.
 */
class SiteAccount
{
    /** Relations to load first when making several. */
    public const RELATIONS = ['roles.permissions', 'permissions', 'userPreferences'];

    /** @var Collection<int, Permission>|null */
    private ?Collection $siteAttributes = null;

    public function __construct(private Site $site) {}

    /** @return array<string, mixed> */
    public function make(User $user): array
    {
        return [
            'cid' => $user->id,
            'active' => $user->isActive(),
            'name' => [
                'first' => $user->fullName('F'),
                'short' => $user->fullName('FL'),
                'full' => $user->fullName('FLC'),
            ],
            'avatar_url' => $user->discordAvatarUrl(),
            'roles' => $user->isActive() ? $user->sortedRoles()->pluck('name')->all() : [],
            'attributes' => $user->isActive() ? $this->attributes($user) : [],
            'settings' => (object) $this->settings($user),
            'sessions_valid_from' => $user->sessions_valid_from?->toIso8601ZuluString(),
            // Only for sites that limit something by division
            ...(config("ozsystems.division_attributes.{$this->site->key}") ? [
                'divisions' => (object) ($user->isActive() ? $user->divisionAttributes($this->site->key) : []),
            ] : []),
        ];
    }

    /** @return array<int, string> */
    private function attributes(User $user): array
    {
        $attributes = $user->isLeadDeveloper()
            ? $this->siteAttributes ??= Permission::where('site', $this->site->key)->get()
            : $user->permissions->concat($user->roles->flatMap->permissions)->where('site', $this->site->key);

        return $attributes->pluck('name')->unique()->sort()->values()->all();
    }

    /** @return array<string, int> */
    private function settings(User $user): array
    {
        return collect(config("ozsystems.site_settings.{$this->site->key}", []))
            ->mapWithKeys(fn (string $setting) => [$setting => (int) $user->getUserPreferencesOrCreate()->{$setting}])
            ->all();
    }
}
