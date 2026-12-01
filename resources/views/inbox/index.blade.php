@extends('layouts.workspace')
@section('title', 'Notifikasi')

@section('workspace')
    <div class="operation-heading">
        <div><h1>Notifikasi</h1><p>{{ $unread }} belum dibaca</p></div>
        @if($unread)
            <form method="post" action="{{ route('inbox.read-all') }}">@csrf<button class="operation-secondary" type="submit">Tandai semua sudah dibaca</button></form>
        @endif
    </div>
    <div class="operation-actions operation-back">
        <a class="operation-secondary" href="{{ route('inbox.index') }}">Semua</a>
        <a class="operation-secondary" href="{{ route('inbox.index', ['unread' => 1]) }}">Belum dibaca</a>
    </div>
    <section class="workspace-card operation-stack">
        @forelse($notifications as $notification)
            <article class="operation-history">
                <div>
                    <strong>{{ $notification->title }}</strong>
                    <p>{{ $notification->message }}</p>
                    <span>{{ \App\Support\SchoolTime::display($notification->created_at) }} · {{ $notification->read_at ? 'Sudah dibaca' : 'Belum dibaca' }}</span>
                </div>
                <div class="operation-actions">
                    @if($notification->path)<a class="operation-link" href="{{ $notification->path }}">Buka detail</a>@endif
                    @unless($notification->read_at)
                        <form method="post" action="{{ route('inbox.read', $notification) }}">@csrf<button class="operation-secondary" type="submit">Tandai sudah dibaca</button></form>
                    @endunless
                </div>
            </article>
        @empty
            <p class="operation-meta">Belum ada notifikasi yang sesuai.</p>
        @endforelse
    </section>
    {{ $notifications->links() }}
@endsection
