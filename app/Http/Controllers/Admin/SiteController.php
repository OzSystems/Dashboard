<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\Site;
use App\Models\SiteClient;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SiteController extends Controller
{
    public function index(): View
    {
        return view('admin.sites.index', [
            'sites' => Site::withCount('signedInUsers')->orderBy('name')->get(),
        ]);
    }

    public function create(): View
    {
        return view('admin.sites.form', ['site' => new Site(['members' => Site::MEMBERS_SIGNED_IN, 'enabled' => true])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request, new Site);
        $secret = Str::random(64);

        $site = DB::transaction(function () use ($data, $secret) {
            $client = (new SiteClient)->forceFill([
                'name' => $data['name'],
                'secret' => $secret,
                'redirect_uris' => $data['redirect_uris'],
                'grant_types' => ['authorization_code', 'client_credentials'],
                'revoked' => false,
            ]);
            $client->save();

            return Site::create([
                'key' => $data['key'],
                'name' => $data['name'],
                'members' => $data['members'],
                'client_id' => $client->id,
                'discord_role_id' => $data['discord_role_id'] ?? null,
            ]);
        });

        Log::info("Site {$site->key} added by {$request->user()->id}");

        return redirect()->route('admin.sites.edit', $site)->with('success', "{$site->name} added.")->with('secret', $secret);
    }

    public function edit(Site $site): View
    {
        return view('admin.sites.form', ['site' => $site]);
    }

    public function update(Request $request, Site $site): RedirectResponse
    {
        $data = $this->validated($request, $site);
        $enabled = $request->boolean('enabled');

        DB::transaction(function () use ($site, $data, $enabled) {
            $site->update(['name' => $data['name'], 'members' => $data['members'], 'enabled' => $enabled]
                + (array_key_exists('discord_role_id', $data) ? ['discord_role_id' => $data['discord_role_id']] : []));
            $site->client->forceFill([
                'name' => $data['name'],
                'redirect_uris' => $data['redirect_uris'],
                'revoked' => ! $enabled,
            ])->save();

            if (! $enabled) {
                $site->client->tokens()->update(['revoked' => true]);
            }
        });

        Log::info("Site {$site->key} saved by {$request->user()->id}");

        return redirect()->route('admin.sites.index')->with('success', "{$site->name} saved.");
    }

    /** A new secret. The old one, and everything issued with it, stops working at once. */
    public function newSecret(Request $request, Site $site): RedirectResponse
    {
        $secret = Str::random(64);

        DB::transaction(function () use ($site, $secret) {
            $site->client->forceFill(['secret' => $secret])->save();
            $site->client->tokens()->update(['revoked' => true]);
        });

        Log::info("New secret for site {$site->key} made by {$request->user()->id}");

        return redirect()->route('admin.sites.edit', $site)->with('success', 'New secret made. The old one no longer works.')->with('secret', $secret);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, Site $site): array
    {
        $request->merge([
            'redirect_uris' => collect(preg_split('/\R/', (string) $request->input('redirect_uris')))->map(trim(...))->filter()->unique()->values()->all(),
        ]);

        return $request->validate([
            'key' => $site->exists ? 'exclude' : ['required', 'max:30', 'regex:/^[a-z0-9]+$/', Rule::unique('sites', 'key')],
            'name' => ['required', 'string', 'max:50'],
            'members' => ['required', Rule::in([Site::MEMBERS_ALL, Site::MEMBERS_SIGNED_IN])],
            'redirect_uris' => ['required', 'array', 'max:5'],
            'redirect_uris.*' => ['string', 'max:255', $this->safeRedirect(...)],
            // Only Lead Developers choose the Discord role, as it could be one with power over the Discord server
            'discord_role_id' => $request->user()->isLeadDeveloper()
                ? ['nullable', 'regex:/^\d{17,20}$/', Rule::unique('sites', 'discord_role_id')->ignore($site->id), Rule::notIn(Role::allDiscordRoleIds())]
                : 'exclude',
        ], [
            'key.regex' => 'The key can only have lower case letters and numbers.',
            'discord_role_id.regex' => 'A Discord role ID is a 17 to 20 digit number.',
            'discord_role_id.unique' => 'That Discord role is already used by another site.',
            'discord_role_id.not_in' => 'That Discord role is already used by a role.',
        ]);
    }

    /** Sign-in codes are sent to this address, so it has to be exact and HTTPS (or this computer, in development). */
    private function safeRedirect(string $attribute, mixed $value, Closure $fail): void
    {
        $url = parse_url((string) $value);
        $local = app()->environment('local', 'testing') && in_array($url['host'] ?? '', ['127.0.0.1', 'localhost'], true);

        if ($url === false || empty($url['host']) || ! in_array($url['scheme'] ?? '', $local ? ['http', 'https'] : ['https'], true)
            || isset($url['fragment']) || isset($url['user']) || preg_match('/[*\s\\\\]/', (string) $value)) {
            $fail('Each callback address must be a full https:// address.');
        }
    }
}
