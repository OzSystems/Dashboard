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
3. Run the migrations and seed the roles:

   ```sh
   php artisan migrate --seed
   ```

4. Bring the existing OzBays accounts across (reads the `ozbays` database on the same MySQL server by default;
   see `OZBAYS_DB_*` in `.env`). It is safe to run more than once.

   ```sh
   php artisan ozsystems:import-ozbays --dry-run   # show the counts first
   php artisan ozsystems:import-ozbays
   ```

5. `php artisan serve` and open http://localhost:8000.

The site styling is plain CSS in `public/css/site.css`, so no Node build step is needed.

## Tests

```sh
php artisan test
```

Tests run against an in-memory SQLite database. VATSIM and Discord calls are faked.
