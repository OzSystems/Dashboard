# OzSystems

The account hub for the Oz projects: **OzBays**, **OzServer** and **OzPAX**. Members sign in once with VATSIM
(or with a Discord account they have linked), manage their profile here, and every project reads the same account,
roles and permissions from OzSystems.

Built on Laravel 13 with [spatie/laravel-permission](https://spatie.be/docs/laravel-permission) for roles.

## What is here so far

- **Sign in** with VATSIM Connect, or with Discord once it is linked.
- **Accounts** keyed by VATSIM CID. Name and email are refreshed from VATSIM on every sign in.
- **Profile page**: account details, display name format, email and Discord notification preferences, OzBays
  settings, and Discord link / join server / unlink.
- **Roles and permissions** matching OzBays (Lead Developer, Maintainer, Contributor, Developer, Pilot). New
  accounts start as Pilot.
- **User list and roles**: find users, give and remove roles, make new roles and choose their attributes. Nobody
  can hand out more than they have themselves.
- **Discord sync**: hourly Discord roles and nicknames, off unless `DISCORD_SYNC_ENABLED=true`.
- **OzBays import**: `php artisan ozsystems:import-ozbays` copies users, preferences, roles and role assignments
  across from the OzBays database.

Sharing accounts with the other three sites (SSO) comes next.

## Setup (XAMPP)

```sh
composer install
cp .env.example .env
php artisan key:generate
```

1. Create an empty MySQL database called `ozsystems`.
2. Fill in `CONNECT_*` and `DISCORD_*` in `.env`, and register these redirect URIs:
   - VATSIM Connect: `{APP_URL}/auth/connect/validate`
   - Discord: `{APP_URL}/auth/discord/callback` and `{APP_URL}/profile/discord/callback`
3. Run the migrations, which also make the starting roles and attributes:

   ```sh
   php artisan migrate
   php artisan passport:keys
   ```

4. Bring the existing OzBays accounts across (reads the `ozbays` database on the same MySQL server by default;
   see `OZBAYS_DB_*` in `.env`). Run it at the cutover: running it again later overwrites profile changes made here
   since, and gives back OzBays roles that were removed here.

   ```sh
   php artisan ozsystems:import-ozbays --dry-run   # show the counts first
   php artisan ozsystems:import-ozbays
   ```

5. `php artisan serve` and open http://localhost:8000.

The site styling is plain CSS in `public/css/site.css`, so no Node build step is needed.

## Adding an attribute

Attributes (permissions) are made in migrations only. Lead Developer gets every new one automatically.

```php
use App\Support\Attributes;

public function up(): void
{
    // name, group on the Roles page, description, existing roles to give it to straight away
    Attributes::add('manage events', 'OzPAX', 'Create and edit events', ['Maintainer']);
}

public function down(): void
{
    Attributes::remove('manage events');
}
```

## Signing in to the other sites

Run `php artisan passport:keys` once per install (never commit the keys), then add each site under **Sites** and put its
client ID and secret in that site's `.env`.

1. The site sends the browser to `/oauth/authorize` with `state` and PKCE (S256). Anyone not signed in goes straight on
   to VATSIM and is then sent back to the site. With `prompt=none` they are returned with `login_required` instead.
2. The site's server swaps the code at `/oauth/token`, then reads `GET /api/v1/me`.
3. Every five minutes the site reads `GET /api/v1/accounts` with its own (client credentials) token, following `next`
   with `?after=`. Sites keep this only as a temporary copy, and store nothing
   about a person but their CID.
   A site can save the few settings it has its own page for (`ozsystems.site_editable_settings`, such as OzBays' Hoppie
   messages) with `PATCH /api/v1/accounts/{cid}/settings` and that same token.

Sites are sent display names, roles, and only their own attributes and settings. They are never sent emails.

## Emails

OzSystems does not send emails itself. On the Users page, the Lead Developer can copy the addresses of everyone who has
turned emails on, to paste into the Bcc of an email in their own email app.

## Discord sync

Anyone in the Discord server without a linked account here is marked as not linked and loses their managed roles, so
only turn the sync on where the full, live set of accounts is.

```sh
php artisan discord:sync-roles --dry-run   # counts only, changes nothing
php artisan discord:sync-roles             # needs DISCORD_SYNC_ENABLED=true
```

It stops without changing anything if more than `DISCORD_SYNC_MAX_NEWLY_UNLINKED` (10) members would newly be marked
as not linked. The hourly run needs Laravel's scheduler (`php artisan schedule:run` every minute).

## Tests

```sh
php artisan test
```

Tests run against an in-memory SQLite database. VATSIM and Discord calls are faked.
