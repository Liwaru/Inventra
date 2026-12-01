<section class="workspace-card operation-stack">
    <h2>Riwayat proses</h2>
    @forelse($history as $event)
        <div class="operation-history">
            <strong>{{ $event->event }}</strong>
            <span>{{ $event->actor?->name ?? 'Akun tidak tersedia' }} · {{ \App\Support\SchoolTime::display($event->created_at) }}</span>
            @if($event->details)<p>{{ $event->details }}</p>@endif
        </div>
    @empty <p class="operation-meta">Belum ada aktivitas.</p>
    @endforelse
</section>
