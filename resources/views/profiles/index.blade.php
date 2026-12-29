@extends('layouts.app')

@section('title', 'FansAPI profiles')

@section('content')
    <header class="page">
        <h1>FansAPI profiles</h1>
        <span class="muted">Last valid upstream data · refresh attempts · <a href="/horizon">Horizon</a></span>
    </header>

    <form class="search" method="get" action="/">
        <input type="search" name="q" value="{{ $q }}" placeholder="Search username or name (Scout)">
        <button type="submit">Search</button>
        @if ($q !== '')
            <a href="/" style="align-self:center">Clear</a>
        @endif
    </form>

    <table>
        <thead>
        <tr>
            <th>Username</th>
            <th>Name</th>
            <th>Likes (last valid)</th>
            <th>Revision</th>
            <th>Last attempt</th>
            <th>Last success</th>
            <th>Next refresh</th>
        </tr>
        </thead>
        <tbody>
        @forelse ($profiles as $profile)
            <tr>
                <td><a href="{{ route('profiles.show', $profile) }}"><strong>{{ $profile->username }}</strong></a></td>
                <td>{{ $profile->name ?? '—' }}</td>
                <td class="mono">{{ $profile->likes ?? '—' }}</td>
                <td class="mono">{{ $profile->revision ?? '—' }}</td>
                <td>
                    @if ($profile->last_attempt_status === 'success')
                        <span class="badge badge-ok">success</span>
                    @elseif (in_array($profile->last_attempt_status, ['rate_limited', 'transient_failure'], true))
                        <span class="badge badge-warn">{{ $profile->last_attempt_status }}</span>
                    @elseif ($profile->last_attempt_status)
                        <span class="badge badge-err">{{ $profile->last_attempt_status }}</span>
                    @else
                        —
                    @endif
                </td>
                <td class="mono">{{ $profile->last_success_at?->toDateTimeString() ?? '—' }}</td>
                <td class="mono">{{ $profile->next_refresh_at?->toDateTimeString() ?? '—' }}</td>
            </tr>
        @empty
            <tr><td colspan="7" class="empty">No profiles found. Run <span class="mono">php artisan workload:run</span> to create demo data.</td></tr>
        @endforelse
        </tbody>
    </table>
@endsection
