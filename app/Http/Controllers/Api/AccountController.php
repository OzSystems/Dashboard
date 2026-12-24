<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\DiscordRoleSync;
use App\Support\SiteAccount;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class AccountController extends Controller
{
    private const PER_PAGE = 500;

    /** The member signing in to a site. */
    public function me(Request $request): JsonResponse
    {
        $site = $request->attributes->get('site');
        $user = $request->attributes->get('account');

        $first = $site->recordSignIn($user);
        $user->forceFill(['last_seen' => now()])->saveQuietly(); // sites do not keep their own
        Log::info("{$user->id} signed in to {$site->key}");

        // The site's Discord role, once the site has its answer, so Discord never slows a sign-in down
        if ($first) {
            defer(fn () => app(DiscordRoleSync::class)->giveSiteRole($user, $site));
        }

        return response()->json([
            'account' => (new SiteAccount($site))->make($user->load(SiteAccount::RELATIONS)),
            'server_time' => now()->toIso8601ZuluString(),
        ])->header('Cache-Control', 'no-store');
    }

    /**
     * Saves settings a member changed on the site itself: only the site's own (ozsystems.site_editable_settings), and
     * only for members it may see. Returns the account as it is now.
     */
    public function updateSettings(Request $request, int $cid): JsonResponse
    {
        $site = $request->attributes->get('site');
        $editable = config("ozsystems.site_editable_settings.{$site->key}", []);
        abort_if($editable === [], 403);

        $data = $request->validate([
            'settings' => 'required|array:'.implode(',', $editable),
            'settings.*' => 'required|boolean',
        ]);

        $user = $site->accounts()->findOrFail($cid);
        abort_unless($user->isActive(), 403);

        $user->getUserPreferencesOrCreate()->update(array_map(fn ($value) => (int) (bool) $value, $data['settings']));
        Log::info("{$user->id} changed settings on {$site->key}: ".implode(', ', array_keys($data['settings'])));

        return response()->json([
            'account' => (new SiteAccount($site))->make($user->load(SiteAccount::RELATIONS)),
        ])->header('Cache-Control', 'no-store');
    }

    /**
     * Every account the site may see, in CID order, for its five-minute sync. Pages with ?after={cid}; next is null
     * on the last page. Sites hold only a temporary copy; an account missing from a full read has to go. Send back the ETag as
     * If-None-Match to get an empty 304 when a page has not changed.
     */
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['after' => 'integer|min:0']);
        $site = $request->attributes->get('site');

        $users = $site->accounts()->with(SiteAccount::RELATIONS)
            ->where('id', '>', (int) ($data['after'] ?? 0))
            ->orderBy('id')
            ->limit(self::PER_PAGE + 1)
            ->get();

        $page = $users->take(self::PER_PAGE);
        $next = $users->count() > self::PER_PAGE ? $page->last()->id : null;
        $accounts = new SiteAccount($site);

        if ($next === null) {
            $site->update(['last_synced_at' => now()]);
        }

        $response = response()->json([
            'accounts' => $page->map(fn ($user) => $accounts->make($user))->values(),
            'next' => $next,
        ]);

        $response->setEtag(hash('sha256', $response->getContent()));
        $response->headers->set('Cache-Control', 'private, no-cache');
        $response->isNotModified($request);

        return $response;
    }
}
