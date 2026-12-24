<?php

namespace App\Services;

use App\Models\Site;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use RuntimeException;
use Spatie\Permission\Models\Role;
use Throwable;

/**
 * Makes Discord roles and nicknames match accounts here: their roles' Discord roles, their news roles, and the
 * Discord role of each site they have signed in to. Anyone in the server without a linked account gets the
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
    public function __construct(private Discord $discord) {}

    /**
     * @return array{checked: int, changes: int, updated: int, failed: int, newly_unlinked: int, revoked: int, notified: int}
     *
     * @throws RuntimeException when the changes look like accounts are missing here
     */
    public function run(bool $dryRun = false): array
    {
        $config = config('discord.sync');
        $unlinkedRole = (string) $config['unlinked_role'];
        $relinkRole = (string) ($config['relink_role'] ?? '');
        $newsRoles = array_map('strval', array_filter($config['news_roles']));
        $excluded = array_map('strval', $config['excluded_ids']);

        $managed = Role::whereNotNull('discord_role_id')->pluck('discord_role_id')
            ->merge(Site::whereNotNull('discord_role_id')->pluck('discord_role_id'))
            ->merge(array_values($newsRoles))->push($unlinkedRole)->push($relinkRole)
            ->map(fn ($id) => (string) $id)->filter()->unique()->values()->all();

        $users = User::whereNotNull('discord_user_id')->with('roles', 'userPreferences', 'sites')->get()
            ->keyBy(fn (User $user) => (string) $user->discord_user_id);

        $members = $this->discord->guildMembers();
        $revoked = $dryRun ? [] : $this->revokedAuthorizations($users, $members);
        $users = $users->toBase()->except(array_keys($revoked)); // by Discord ID, not by CID as Eloquent's except would

        // Roles a linked member has and someone not linked does not: having any means they were linked until now
        $linkedOnly = array_diff($managed, [$unlinkedRole, $relinkRole]);

        // Work out every change before making any
        $checked = 0;
        $newlyUnlinked = 0;
        $changes = [];
        $notify = [];

        foreach ($members as $member) {
            $discordId = (string) $member['user']['id'];

            if (in_array($discordId, $excluded, true)) {
                continue;
            }

            $checked++;
            $user = $users->get($discordId);
            $current = array_map('strval', $member['roles'] ?? []);

            $target = $user ? $this->targetRoles($user, $newsRoles) : array_filter([$unlinkedRole, $relinkRole]);
            if ($user && $relinkRole !== '' && ! $user->hasStoredDiscordAuthorization()) {
                $target[] = $relinkRole;
            }
            $nickname = mb_substr((string) ($user ? $user->fullName('FLC') : $member['user']['username']), 0, 32);

            if (! $user && ! in_array($unlinkedRole, $current, true)) {
                $newlyUnlinked++;

                // Not someone who has just joined the server: they had access, and now do not
                if (isset($revoked[$discordId]) || array_intersect($current, $linkedOnly) !== []) {
                    $notify[$discordId] = true;
                }
            }

            $roles = array_values(array_unique([...array_diff($current, $managed), ...$target]));
            $rolesDiffer = array_diff($roles, $current) !== [] || array_diff($current, $roles) !== [];

            if ($rolesDiffer || $nickname !== ($member['nick'] ?? null)) {
                $changes[$discordId] = ['nickname' => $nickname, 'roles' => $roles];
            }
        }

        $result = ['checked' => $checked, 'changes' => count($changes), 'updated' => 0, 'failed' => 0, 'newly_unlinked' => $newlyUnlinked, 'revoked' => count($revoked), 'notified' => 0];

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

        foreach ($changes as $discordId => $change) {
            try {
                $this->discord->updateGuildMember((string) $discordId, $change['nickname'], $change['roles']);
                $result['updated']++;

                if (isset($notify[$discordId]) && $this->tellRestricted((string) $discordId)) {
                    $result['notified']++;
                }
            } catch (Throwable $e) {
                $result['failed']++;
                Log::error("Discord role sync failed for Discord user {$discordId}: {$e->getMessage()}");
            }

            Sleep::for(1)->second(); // stay under Discord's rate limit
        }

        if ($result['updated'] > 0 && $config['log_channel']) {
            try {
                $this->discord->sendMessage($config['log_channel'], "DISCORD ROLE SYNC: {$result['updated']}/{$checked} members updated.");
            } catch (Throwable $e) {
                Log::error("Failed to send the Discord role sync summary: {$e->getMessage()}");
            }
        }

        return $result;
    }

    /**
     * Gives a member a site's Discord role straight away, on their first sign-in to it, rather than at the next
     * next run (every 10 minutes). Only where the sync is on, so a copy of OzSystems elsewhere never touches the server. A failure
     * is logged and left to that run.
     */
    public function giveSiteRole(User $user, Site $site): void
    {
        if (! config('discord.sync.enabled') || ! $site->discord_role_id || ! $user->discord_user_id || ! $user->discord_member) {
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
     * @param  array<string, string>  $newsRoles
     * @return array<int, string>
     */
    private function targetRoles(User $user, array $newsRoles): array
    {
        $roles = $user->roles->pluck('discord_role_id')
            // One for each site they have signed in to, so the server can see who uses what
            ->merge($user->sites->pluck('discord_role_id'))
            ->filter()->map(fn ($id) => (string) $id)->all();

        foreach ($newsRoles as $preference => $discordRole) {
            if ((int) $user->userPreferences?->{$preference} === 1) {
                $roles[] = $discordRole;
            }
        }

        return array_values(array_unique($roles));
    }
}
