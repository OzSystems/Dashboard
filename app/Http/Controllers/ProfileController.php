<?php

namespace App\Http\Controllers;

use App\Services\DiscordRoleSync;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ProfileController extends Controller
{
    public function show(Request $request): View
    {
        $user = $request->user()->load('roles');

        return view('profile.show', [
            'user' => $user,
            'preferences' => $user->getUserPreferencesOrCreate(),
            'role' => $user->highestRole(),
        ]);
    }

    public function update(Request $request, DiscordRoleSync $discord): RedirectResponse
    {
        // Always the signed-in member's own profile - never trust an id from the form
        $data = $request->validate([
            'name_format' => 'required|integer|between:0,3',
            'gdpr_subscribed_emails' => 'required|boolean',
            'email_feedback' => 'required|boolean',
            'news_general' => 'required|boolean',
            'news_notifications' => 'required|boolean',
            'ozbays_updates' => 'required|boolean',
            'hoppie_usage' => 'required|boolean',
        ]);

        $user = $request->user();

        $user->update(['gdpr_subscribed_emails' => $data['gdpr_subscribed_emails']]);
        $user->getUserPreferencesOrCreate()->update(collect($data)->except('gdpr_subscribed_emails')->all());
        $discord->syncMemberSoon($user); // their nickname and news roles

        return redirect()->route('profile.show')->with('success', 'Your profile has been updated.');
    }
}
