<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\SendStaffEmail;
use App\Mail\StaffEmail;
use App\Models\Email;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Spatie\Permission\Models\Role;
use Throwable;

class EmailController extends Controller
{
    public function index(): View
    {
        return view('admin.emails.index', [
            'emails' => Email::with('author')->withCount('recipients')->latest('id')->paginate(25),
        ]);
    }

    public function create(): View
    {
        return $this->form(new Email);
    }

    public function store(Request $request): RedirectResponse
    {
        $email = Email::create($this->validated($request) + ['created_by' => $request->user()->id]);

        return redirect()->route('admin.emails.edit', $email)->with('success', 'Draft saved. Send yourself a test before sending it.');
    }

    public function edit(Email $email): View
    {
        return $this->form($email);
    }

    public function update(Request $request, Email $email): RedirectResponse
    {
        abort_if($email->isSent(), 403);

        $email->update($this->validated($request));

        return redirect()->route('admin.emails.edit', $email)->with('success', 'Draft saved.');
    }

    public function destroy(Email $email): RedirectResponse
    {
        abort_if($email->isSent(), 403);

        $email->delete();

        return redirect()->route('admin.emails.index')->with('success', 'Draft deleted.');
    }

    /** The saved email as it will look, in the browser. */
    public function preview(Request $request, Email $email): string
    {
        return (new StaffEmail($email, $request->user(), preview: true))->render();
    }

    public function test(Request $request, Email $email): RedirectResponse
    {
        $data = $request->validate(['address' => 'required|email|max:255']);

        try {
            Mail::to($data['address'])->send(new StaffEmail($email, $request->user(), test: true));
        } catch (Throwable $e) {
            report($e);

            return back()->withInput()->with('error', 'The test could not be sent. Check the mail settings in .env.');
        }

        Log::info("Test of email {$email->id} sent by {$request->user()->id}");

        return back()->with('success', "Test sent to {$data['address']}.");
    }

    public function send(Request $request, Email $email): RedirectResponse
    {
        $data = $request->validate(['count' => 'required|integer']);

        $recipients = DB::transaction(function () use ($request, $email, $data) {
            $email = Email::whereKey($email->id)->lockForUpdate()->firstOrFail();
            abort_if($email->isSent(), 403);

            $users = $email->sendable()->pluck('id');

            // Only ever to as many people as they were told
            if ($users->isEmpty() || $users->count() !== (int) $data['count']) {
                return null;
            }

            $email->update(['sent_at' => now(), 'sent_by' => $request->user()->id]);

            return $users->map(fn ($id) => $email->recipients()->create(['user_id' => $id]));
        });

        if ($recipients === null) {
            return redirect()->route('admin.emails.edit', $email)->with('error', 'The number of people has changed, so nothing was sent. Check it and try again.');
        }

        $recipients->each(fn ($recipient) => SendStaffEmail::dispatch($recipient));
        Log::info("Email {$email->id} sent to {$recipients->count()} people by {$request->user()->id}");

        return redirect()->route('admin.emails.edit', $email)->with('success', "Sending to {$recipients->count()} people.");
    }

    private function form(Email $email): View
    {
        $audience = $email->exists ? $email->audience()->count() : 0;
        $withAddress = $email->exists ? $email->withAddress($email->audience())->count() : 0;

        return view('admin.emails.form', [
            'email' => $email,
            'roles' => Role::orderBy('position')->orderBy('id')->get(),
            'count' => $count = $email->exists ? $email->sendable()->count() : 0,
            'noAddress' => $audience - $withAddress,
            'unsubscribed' => $withAddress - $count,
            'statuses' => $email->exists ? $email->recipients()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status') : collect(),
            'mailReady' => ! in_array(config('mail.default'), ['log', 'array'], true) && ! str_ends_with((string) config('mail.from.address'), '@example.com'),
        ]);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'subject' => ['required', 'string', 'max:150', 'not_regex:/[\r\n]/'],
            'body' => 'required|string|max:20000',
            'audience' => ['required', Rule::in(['all', 'roles'])],
            'roles' => 'required_if:audience,roles|array',
            'roles.*' => 'integer|exists:roles,id',
            'essential' => 'boolean',
        ], ['roles.required_if' => 'Choose at least one role.']);

        return [
            'subject' => $data['subject'],
            'body' => $data['body'],
            'role_ids' => $data['audience'] === 'all' ? null : array_map('intval', $data['roles']),
            'essential' => $request->boolean('essential'),
        ];
    }
}
