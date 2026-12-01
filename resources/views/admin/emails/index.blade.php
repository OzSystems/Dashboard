@extends('layouts.app')

@section('title', 'Emails')

@section('content')
    <div class="page-head">
        <div><h1>Emails</h1><p>Write to everyone, or to people with certain roles.</p></div>
        <a href="{{ route('admin.emails.create') }}" class="btn btn-primary">New email</a>
    </div>

    <div class="card table-wrap">
        <table class="table">
            <thead><tr><th>Subject</th><th>To</th><th>People</th><th>Written by</th><th>Status</th></tr></thead>
            <tbody>
                @forelse ($emails as $email)
                    <tr>
                        <td><a href="{{ route('admin.emails.edit', $email) }}">{{ $email->subject }}</a></td>
                        <td>{{ $email->audienceName() }}</td>
                        <td>{{ $email->isSent() ? $email->recipients_count : '' }}</td>
                        <td>{{ $email->author?->fullName('FL') ?? 'Unknown' }}</td>
                        <td>{{ $email->status() }} <span class="desc">{{ $email->sent_at?->format('j M Y, H:i').($email->sent_at ? 'Z' : '') }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="5">No emails yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($emails->hasPages())
        <nav class="pager" aria-label="Pages">
            <span>@if ($emails->previousPageUrl()) <a href="{{ $emails->previousPageUrl() }}">&larr; Newer</a> @endif</span>
            <span>Page {{ $emails->currentPage() }} of {{ $emails->lastPage() }}</span>
            <span>@if ($emails->nextPageUrl()) <a href="{{ $emails->nextPageUrl() }}">Older &rarr;</a> @endif</span>
        </nav>
    @endif
@endsection
