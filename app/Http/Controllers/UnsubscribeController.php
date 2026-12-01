<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** Reached from a signed link in an email, so it works without signing in. */
class UnsubscribeController extends Controller
{
    /** Asks first: mail scanners open every link. */
    public function show(User $user): View
    {
        return view('unsubscribe', ['done' => ! $user->gdpr_subscribed_emails]);
    }

    public function store(User $user): RedirectResponse
    {
        $user->update(['gdpr_subscribed_emails' => false]);

        return redirect()->to(url()->full());
    }
}
