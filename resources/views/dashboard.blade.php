@extends('layouts.workspace')
@section('title', 'Dashboard '.$role->label())

@section('workspace')
    <div class="operation-heading">
        <div><h1>Dashboard {{ $role->label() }}</h1></div>
    </div>
    <section class="workspace-welcome" aria-labelledby="welcome-title">
        <div class="brand-accent" aria-hidden="true"></div>
        <h2 id="welcome-title">Selamat datang, {{ $user->name }}.</h2>
        <p>{{ $intro }}</p>
        <div class="operation-actions dashboard-actions">
            @can('use-catalog')
                <a class="inventra-button operation-button" href="{{ route('catalog.index') }}">Buka katalog</a>
            @elsecan('manage-borrowings')
                <a class="inventra-button operation-button" href="{{ route('borrowings.index', ['status' => 'pending']) }}">Permintaan masuk</a>
            @elsecan('view-inventory')
                <a class="inventra-button operation-button" href="{{ route('inventory.index') }}">{{ $user->can('manage-inventory') ? 'Kelola inventaris' : 'Lihat inventaris' }}</a>
            @endcan
        </div>
    </section>
    <section class="operation-metrics" data-role="{{ $role->value }}" aria-label="Ringkasan operasional">
        @foreach($metrics as $label => $count)
            <div class="workspace-card operation-metric"><span class="operation-meta">{{ $label }}</span><strong>{{ number_format($count, 0, ',', '.') }}</strong></div>
        @endforeach
    </section>
    @if($role === \App\Enums\UserRole::Petugas)
        <section class="workspace-card operation-stack">
            <h2>Jadwal kembali hari ini</h2>
            <p class="operation-meta">
                @if($currentSession)
                    Sesi {{ $currentSession }} sedang berlangsung
                @elseif($schoolBreak)
                    Istirahat sekolah · Tidak ada sesi aktif
                @else
                    Di luar jam sesi belajar
                @endif
            </p>
            <div class="operation-actions">
                @foreach(\App\Support\SchoolSchedule::LABELS as $number => $label)
                    <a class="operation-secondary" href="{{ route('borrowings.index', ['school_date' => $today, 'end_session' => $number, 'scheduled_return' => 1]) }}">{{ $label }} · {{ $sessionReturns[$number] ?? 0 }}</a>
                @endforeach
            </div>
        </section>
    @endif
    @if($trend)
        <section class="workspace-card operation-stack">
            <h2>Tren pengajuan peminjaman</h2>
            <ul class="operation-chart">
                @foreach($trend as $month => $count)
                    <li><span>{{ $month }}</span><meter min="0" max="{{ max(1, max($trend)) }}" value="{{ $count }}" aria-label="Pengajuan {{ $month }}"></meter><strong>{{ $count }}</strong></li>
                @endforeach
            </ul>
        </section>
    @endif
    <section class="operation-stack dashboard-section" aria-labelledby="recent-loans">
        <div class="operation-heading dashboard-subheading"><h2 id="recent-loans">Peminjaman terbaru</h2><a class="operation-link" href="{{ route('borrowings.index') }}">Semua peminjaman</a></div>
        @include('borrowings.table', ['loans' => $recentLoans])
    </section>
    @can('view-reports')
        <div class="workspace-grid">
            <section class="workspace-card operation-stack">
                <h2>Ringkasan kerusakan</h2>
                @forelse($recentDamage as $report)
                    <div class="operation-history"><a class="operation-link" href="{{ route('damage.show', $report) }}">{{ $report->unit->code }} · {{ $report->kind }}</a><x-state :value="$report->status" :labels="\App\Models\DamageReport::STATUSES"/></div>
                @empty <p class="operation-meta">Belum ada laporan kerusakan.</p>
                @endforelse
            </section>
            <section class="workspace-card operation-stack">
                <h2>Progres perbaikan</h2>
                @forelse($recentRepairs as $repair)
                    <div class="operation-history"><a class="operation-link" href="{{ route('repairs.show', $repair) }}">{{ $repair->report->unit->code }}</a><x-state :value="$repair->status" :labels="\App\Models\Repair::STATUSES"/></div>
                @empty <p class="operation-meta">Belum ada perbaikan yang tercatat.</p>
                @endforelse
            </section>
        </div>
        <section class="workspace-card operation-stack">
            <h2>Aktivitas terbaru</h2>
            @forelse($activities as $activity)
                <div class="operation-history"><strong>{{ $activity->event }}</strong><span>{{ $activity->actor?->name ?? 'Akun tidak tersedia' }} · {{ \App\Support\SchoolTime::display($activity->created_at) }}</span></div>
            @empty <p class="operation-meta">Belum ada aktivitas operasional.</p>
            @endforelse
        </section>
    @endcan
@endsection
