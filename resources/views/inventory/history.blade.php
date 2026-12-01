<section class="workspace-card operation-stack">
    <h2>Riwayat penggunaan</h2>
    @forelse ($loans as $loan)
        <div class="operation-history">
            <a class="operation-link" href="{{ route('borrowings.show', $loan) }}">Peminjaman #{{ $loan->id }}</a>
            <span>{{ $loan->borrower->name }} · {{ \App\Support\SchoolTime::display($loan->starts_at) }}</span>
            <x-state :value="$loan->pivot->status" :labels="\App\Models\Borrowing::STATUSES"/>
        </div>
    @empty
        <p class="operation-meta">Unit ini belum memiliki riwayat peminjaman.</p>
    @endforelse
</section>
<section class="workspace-card operation-stack">
    <h2>Riwayat kerusakan</h2>
    @forelse ($damageHistory as $report)
        <div class="operation-history">
            <a class="operation-link" href="{{ route('damage.show', $report) }}">{{ $report->kind }}</a>
            <span>{{ \App\Support\SchoolTime::display($report->reported_at) }}</span>
            <x-state :value="$report->status" :labels="\App\Models\DamageReport::STATUSES"/>
        </div>
    @empty
        <p class="operation-meta">Unit ini belum memiliki riwayat kerusakan.</p>
    @endforelse
</section>
