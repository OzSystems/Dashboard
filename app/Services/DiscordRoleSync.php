<?php

namespace App\Services;

use App\Models\Role;
use App\Models\Site;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use RuntimeException;
use Throwable;

/**
 * Makes Discord roles and nicknames match accounts here: their roles' Discord roles, their news roles, their VATSIM
 * ratings' roles, and the Discord role of each site they have signed in to. Anyone in the server without a linked account gets the
 * "not linked" role and their own Discord username. Discord roles that are not managed here are left alone.
 * (Moved here from OzBays' DiscordRoleSync job.)
 *
 * Members whose Discord sign-in is kept here are checked first: one who has taken OzSystems off their Discord
 * account is unlinked, treated as not linked, and told how to relink (by DM, or in the not-linked channel if their
 * DMs are closed). The relink role marks everyone the bot's /relink is for: members not linked, and linked members
 * whose sign-in is not kept yet.
 */
class DiscordRoleSync
{
    public const UPDATED = 'updated';

    public const NOT_IN_SERVER = 'not_in_server';

    public const PENDING = 'pending';

    private const RELATIONS = ['roles', 'userPreferences', 'sites'];

    /** @var array<int, string>|null */
    private ?array $linkedOnlyRoles = null;

    /** @var array<int, array<int, string>>|null Discord roles by role ID */
    private ?array $discordRolesByRole = null;

    public function __construct(private Discord $discord) {}

    /**
     * @return array{checked: int, changes: int, updated: int, failed: int, newly_unlinked: int, revoked: int, notified: int}
     *
     * @throws RuntimeException when the changes look like accounts are missing here
     */
    public function run(bool $dryRun = false): array
    {
        $config = config('discord.sync');
        $excluded = $this->excludedIds();
        $linkedOnly = $this->linkedOnlyRoles();
        $unlinkedRole = (string) $config['unlinked_role'];

        $members = $this->discord->guildMembers();

        if (! $dryRun) {
            $this->recordWhoIsInTheServer($members);
        }

        $users = User::whereNotNull('discord_user_id')->with(self::RELATIONS)->get()
            ->keyBy(fn (User $user) => (string) $user->discord_user_id);

        $revoked = $dryRun ? [] : $this->revokedAuthorizations($users, $members);
        $users = $users->toBase()->except(array_keys($revoked)); // by Discord ID, not by CID as Eloquent's except would

        // Work out every change before making any
        $checked = 0;
        $newlyUnlinked = 0;
        $toChange = [];

        foreach ($members as $member) {
            $discordId = (string) $member['user']['id'];

            if (in_array($discordId, $excluded, true)) {
                continue;
            }

            $checked++;
            $user = $users->get($discordId);

            if (! $user && ! in_array($unlinkedRole, $this->currentRoles($member), true)) {
                $newlyUnlinked++;
            }

            if ($this->changes($user, $member) !== null) {
                $toChange[$discordId] = $member;
            }
        }

        $result = ['checked' => $checked, 'changes' => count($toChange), 'updated' => 0, 'failed' => 0, 'newly_unlinked' => $newlyUnlinked, 'revoked' => count($revoked), 'notified' => 0];

        if ($dryRun) {
            return $result;
        }

        if ($newlyUnlinked > (int) $config['max_newly_unlinked']) {
            throw new RuntimeException("Discord role sync stopped: {$newlyUnlinked} members would newly be marked as not linked (the limit is {$config['max_newly_unlinked']}). Accounts are probably missing here. Nothing was changed.");
        }

        foreach ($revoked as $user) {
            $user->forgetDiscord();
            $user->save();
            Log::info("{$user->id} took OzSystems off their Discord account; Discord unlinked");
        }

        foreach ($toChange as $discordId => $member) {
            $discordId = (string) $discordId;

            // Their account as it is now: they may have linked, or been given a role, since this run started
            $user = User::where('discord_user_id', $discordId)->with(self::RELATIONS)->first();
            $changes = $this->changes($user, $member);

            if ($changes === null) {
                continue;
            }

            $complete = $this->apply($discordId, $changes);
            $result[$complete ? 'updated' : 'failed']++;

            // Not someone who has just joined the server: they had access, and now do not
            $current = $this->currentRoles($member);
            $lostAccess = ! $user && ! in_array($unlinkedRole, $current, true)
                && (isset($revoked[$discordId]) || array_intersect($current, $linkedOnly) !== []);

            // Told once it is done: a failed change is tried again next run, and they are not to be told each time
            if ($complete && $lostAccess && $this->tellRestricted($discordId)) {
                $result['notified']++;
            }

            Sleep::for(1)->second(); // stay under Discord's rate limit
        }

        if ($result['updated'] > 0 && $config['log_channel']) {
            try {
                $failed = $result['failed'] > 0 ? " {$result['failed']} failed." : '';
                $this->discord->sendMessage($config['log_channel'], "DISCORD ROLE SYNC: {$result['updated']}/{$checked} members updated.{$failed}");
            } catch (Throwable $e) {
                Log::error("Failed to send the Discord role sync summary: {$e->getMessage()}");
            }
        }

        return $result;
    }

    /**
     * Brings one member up to date straight away: whether they are in the server, and (where the sync is on) their
     * roles and nickname. Anything that fails is logged and left to the next run.
     *
     * @return string UPDATED, NOT_IN_SERVER, or PENDING when the next run has to finish it
     */
    public function syncMember(User $user): string
    {
        $discordId = (string) $user->discord_user_id;

        if ($discordId === '') {
            return self::NOT_IN_SERVER;
        }

        try {
            $member = $this->discord->guildMember($discordId);
        } catch (Throwable $e) {
            Log::error("Could not look up {$user->id} in the Discord server: {$e->getMessage()}");

            return self::PENDING;
        }

        $user->forceFill(['discord_member' => $member !== null])->save();

        if ($member === null) {
            return self::NOT_IN_SERVER;
        }

        if (! config('discord.sync.enabled')) {
            return self::PENDING;
        }

        if (in_array($discordId, $this->excludedIds(), true)) {
            return self::UPDATED;
        }

        $changes = $this->changes($user->load(self::RELATIONS), $member);

        return $changes === null || $this->apply($discordId, $changes) ? self::UPDATED : self::PENDING;
    }

    /**
     * syncMember once the page has been sent, so Discord never slows it down. Only where the sync is on, so a copy
     * of OzSystems elsewhere never touches the server.
     */
    public function syncMemberSoon(User $user): void
    {
        if (config('discord.sync.enabled') && $user->discord_user_id) {
            defer(fn () => $this->syncMember($user->fresh()));
        }
    }

    /**
     * Gives a member a site's Discord role straight away, on their first sign-in to it, rather than at the next
     * next run (every 10 minutes). Only where the sync is on, so a copy of OzSystems elsewhere never touches the
     * server. A failure (such as not being in the server) is logged and left to that run.
     */
    public function giveSiteRole(User $user, Site $site): void
    {
        if (! config('discord.sync.enabled') || ! $site->discord_role_id || ! $user->discord_user_id) {
            return;
        }

        try {
            $this->discord->addGuildMemberRole((string) $user->discord_user_id, (string) $site->discord_role_id);
        } catch (Throwable $e) {
            Log::error("Could not give {$user->id} the {$site->key} Discord role: {$e->getMessage()}");
        }
    }

    /**
     * Linked members in the server whose kept Discord sign-in Discord says was taken away. Only a clear answer
     * counts: when Discord cannot say, the member is left as they are.
     *
     * @param  Collection<string, User>  $users  by Discord ID
     * @param  array<int, array<string, mixed>>  $members
     * @return array<string, User> by Discord ID
     */
    private function revokedAuthorizations(Collection $users, array $members): array
    {
        $revoked = [];

        foreach ($members as $member) {
            $user = $users->get((string) $member['user']['id']);

            if ($user?->hasStoredDiscordAuthorization() && $this->discord->checkAuthorization($user) === Discord::REVOKED) {
                $revoked[(string) $member['user']['id']] = $user;
            }
        }

        return $revoked;
    }

    /** Tells a member they have lost access and how to get it back: by DM, or in the not-linked channel if DMs are closed. */
    private function tellRestricted(string $discordId): bool
    {
        $message = 'Your access to the OzSystems Discord server has been restricted, because your Discord account is no longer '
            .'linked to OzSystems. Relink it to get your access back: '.route('profile.discord.refresh');

        try {
            $this->discord->sendDirectMessage($discordId, $message);

            return true;
        } catch (Throwable) {
            // Most often they only take DMs from friends
        }

        $channel = (string) config('discord.sync.unlinked_channel');
        if ($channel === '') {
            return false;
        }

        try {
            $this->discord->sendMessage($channel, "<@{$discordId}> {$message}", [$discordId]);

            return true;
        } catch (Throwable $e) {
            Log::error("Could not tell Discord user {$discordId} their access was restricted: {$e->getMessage()}");

            return false;
        }
    }

    /**
     * Saves who is in the server, however they joined, so the profile page only offers to join to those who are not.
     *
     * @param  array<int, array<string, mixed>>  $members
     */
    private function recordWhoIsInTheServer(array $members): void
    {
        $ids = array_map(fn (array $member) => (string) $member['user']['id'], $members);

        if ($ids === []) {
            return; // never the case for a server the bot is in
        }

        User::whereIn('discord_user_id', $ids)->where('discord_member', false)->update(['discord_member' => true]);
        User::where('discord_member', true)
            ->where(fn ($query) => $query->whereNull('discord_user_id')->orWhereNotIn('discord_user_id', $ids))
            ->update(['discord_member' => false]);
    }

    /**
     * What has to change for a member of the server to match their account ($user is null when nobody is linked).
     *
     * @param  array<string, mixed>  $member
     * @return array{add: array<int, string>, remove: array<int, string>, nickname: ?string}|null null for nothing
     */
    private function changes(?User $user, array $member): ?array
    {
        $current = $this->currentRoles($member);
        $target = $user ? $this->targetRoles($user) : array_values(array_filter([
            (string) config('discord.sync.unlinked_role'),
            (string) config('discord.sync.relink_role'),
        ]));
        $nickname = mb_substr((string) ($user ? $user->fullName('FLC') : $member['user']['username']), 0, 32);

        $changes = [
            'add' => array_values(array_diff($target, $current)),
            'remove' => array_values(array_diff(array_intersect($current, $this->managedRoles()), $target)),
            'nickname' => $nickname !== ($member['nick'] ?? null) ? $nickname : null,
        ];

        return $changes['add'] === [] && $changes['remove'] === [] && $changes['nickname'] === null ? null : $changes;
    }

    /**
     * Makes each change on its own, so one Discord refuses (a deleted role, or a role or member above the bot's own
     * role) does not lose the member the rest.
     *
     * @param  array{add: array<int, string>, remove: array<int, string>, nickname: ?string}  $changes
     * @return bool whether all of them were made
     */
    private function apply(string $discordId, array $changes): bool
    {
        $complete = true;
        $try = function (string $what, callable $change) use ($discordId, &$complete) {
            try {
                $change();
            } catch (Throwable $e) {
                $complete = false;
                Log::error("Discord role sync could not {$what} for Discord user {$discordId}: {$e->getMessage()}");
            }
        };

        foreach ($changes['remove'] as $role) {
            $try("remove role {$role}", fn () => $this->discord->removeGuildMemberRole($discordId, $role));
        }
        foreach ($changes['add'] as $role) {
            $try("add role {$role}", fn () => $this->discord->addGuildMemberRole($discordId, $role));
        }
        if ($changes['nickname'] !== null) {
            $try('set the nickname', fn () => $this->discord->setNickname($discordId, $changes['nickname']));
        }

        return $complete;
    }

    /** @return array<int, string> */
    private function currentRoles(array $member): array
    {
        return array_map('strval', $member['roles'] ?? []);
    }

    /** @return array<int, string> */
    private function excludedIds(): array
    {
        return array_map('strval', config('discord.sync.excluded_ids'));
    }

    /** @return array<string, string> Discord role by the preference that turns it on */
    private function newsRoles(): array
    {
        return array_map('strval', array_filter(config('discord.sync.news_roles')));
    }

    /** @return array<string, array<int, string>> Discord role by VATSIM's number for the rating, by the column that has it */
    private function ratingRoles(): array
    {
        return config('discord.sync.rating_roles', []);
    }

    /** @return array<int, string> every Discord role this gives and takes away */
    private function managedRoles(): array
    {
        return array_values(array_unique(array_filter([
            ...$this->linkedOnlyRoles(),
            (string) config('discord.sync.unlinked_role'),
            (string) config('discord.sync.relink_role'),
        ])));
    }

    /**
     * Roles a linked member has and someone not linked does not: having any means they were linked until now.
     *
     * @return array<int, string>
     */
    private function linkedOnlyRoles(): array
    {
        return $this->linkedOnlyRoles ??= collect(Role::allDiscordRoleIds())
            ->merge(Site::whereNotNull('discord_role_id')->pluck('discord_role_id'))
            ->merge(array_values($this->newsRoles()))
            ->merge(collect($this->ratingRoles())->flatten())
            ->map(fn ($id) => (string) $id)->filter()->unique()->values()->all();
    }

    /** @return array<int, string> */
    private function targetRoles(User $user): array
    {
        // Read through our own Role, whichever class a cached config makes $user->roles: the list must never arrive as text
        $this->discordRolesByRole ??= Role::whereNotNull('discord_role_ids')->get()->pluck('discord_role_ids', 'id')->all();

        $roles = $user->roles->flatMap(fn ($role) => $this->discordRolesByRole[$role->id] ?? [])->toBase()
            // One for each site they have signed in to, so the server can see who uses what
            ->merge($user->sites->pluck('discord_role_id'))
            ->filter()->map(fn ($id) => (string) $id)->all();

        foreach ($this->newsRoles() as $preference => $discordRole) {
            if ((int) $user->userPreferences?->{$preference} === 1) {
                $roles[] = $discordRole;
            }
        }

        // None for a member VATSIM has not been asked about yet
        foreach ($this->ratingRoles() as $column => $discordRoles) {
            if ($user->{$column} !== null && isset($discordRoles[$user->{$column}])) {
                $roles[] = (string) $discordRoles[$user->{$column}];
            }
        }

        $relinkRole = (string) config('discord.sync.relink_role');
        if ($relinkRole !== '' && ! $user->hasStoredDiscordAuthorization()) {
            $roles[] = $relinkRole;
        }

        return array_values(array_unique($roles));
    }
}
