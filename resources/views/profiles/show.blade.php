@extends('layouts.app')

@section('title', $profile->username.' — FansAPI')

@section('content')
    <header class="page">
        <h1>{{ $profile->username }}</h1>
        <a href="{{ route('profiles.index') }}">← Back to profiles</a>
    </header>

    <div class="card">
        <dl class="grid">
            <dt>Name</dt><dd>{{ $profile->name ?? '—' }}</dd>
            <dt>Display name</dt><dd>{{ $profile->display_name ?? '—' }}</dd>
            <dt>About</dt><dd>{{ $profile->about ?? '—' }}</dd>
            <dt>Likes (last valid)</dt><dd class="mono">{{ $profile->likes ?? '—' }}</dd>
            <dt>Revision (last accepted)</dt><dd class="mono">{{ $profile->revision ?? '—' }}</dd>
            <dt>Last attempt</dt><dd class="mono">{{ $profile->last_attempt_status ?? '—' }} @ {{ $profile->last_attempt_at?->toDateTimeString() }}</dd>
            <dt>Last attempt error</dt><dd class="mono">{{ $profile->last_attempt_error ?? '—' }}</dd>
            <dt>Last successful refresh</dt><dd class="mono">{{ $profile->last_success_at?->toDateTimeString() ?? '—' }}</dd>
            <dt>Failure count</dt><dd class="mono">{{ $profile->failure_count }}</dd>
            <dt>Next refresh</dt><dd class="mono">{{ $profile->next_refresh_at?->toDateTimeString() ?? '—' }}</dd>
        </dl>
    </div>

    <h2>Stored payload (last valid response)</h2>
    <pre>{{ json_encode($profile->payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre>

    <h2>Recent attempts</h2>
    <table>
        <thead>
        <tr><th>Attempt</th><th>Outcome</th><th>HTTP</th><th>Revision</th><th>Likes</th><th>Error</th><th>At</th></tr>
        </thead>
        <tbody>
        @forelse ($attempts as $attempt)
            <tr>
                <td class="mono">{{ $attempt->attempt }}</td>
                <td>
                    @if ($attempt->outcome === 'success')
                        <span class="badge badge-ok">{{ $attempt->outcome }}</span>
                    @elseif (in_array($attempt->outcome, ['rate_limited', 'transient_failure'], true))
                        <span class="badge badge-warn">{{ $attempt->outcome }}</span>
                    @else
                        <span class="badge badge-err">{{ $attempt->outcome }}</span>
                    @endif
                </td>
                <td class="mono">{{ $attempt->http_status ?? '—' }}</td>
                <td class="mono">{{ $attempt->incoming_revision ?? '—' }}</td>
                <td class="mono">{{ $attempt->incoming_likes ?? '—' }}</td>
                <td class="mono">{{ $attempt->error ?? '—' }}</td>
                <td class="mono">{{ $attempt->created_at?->toDateTimeString() }}</td>
            </tr>
        @empty
            <tr><td colspan="7" class="empty">No attempts recorded.</td></tr>
        @endforelse
        </tbody>
    </table>
@endsection
