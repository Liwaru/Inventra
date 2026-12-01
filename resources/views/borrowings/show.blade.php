@extends('layouts.workspace')
@section('title', 'Detail peminjaman')

@section('workspace')
    <a class="operation-link operation-back" href="{{ route('borrowings.index') }}">← Kembali ke peminjaman</a>
    <div class="operation-heading">
        <div><h1>Peminjaman #{{ $loan->id }}</h1><p>{{ $loan->items->count() }} unit dalam pengajuan · {{ $loan->items->where('status', 'returned')->count() }} sudah kembali</p></div>
        @include('borrowings.status')
    </div>
    <section class="workspace-card operation-stack">
        <h2>Rincian peminjaman</h2>
        <dl class="operation-detail">
            <div><dt>Peminjam</dt><dd>{{ $loan->borrower->name }}</dd></div>
            <div><dt>Keperluan</dt><dd>{{ $loan->purpose }}</dd></div>
            <div><dt>Jadwal mulai</dt><dd>{{ \App\Support\SchoolSchedule::startLabel($loan) }}</dd></div>
            <div><dt>Batas pengembalian</dt><dd>{{ \App\Support\SchoolSchedule::dueLabel($loan) }}</dd></div>
            @if($range = \App\Support\SchoolSchedule::rangeLabel($loan))
                <div><dt>Tanggal dan sesi</dt><dd>{{ \App\Support\SchoolSchedule::dateLabel($loan) }} · {{ $range }}</dd></div>
            @endif
            <div><dt>Catatan peminjam</dt><dd>{{ $loan->notes ?: '—' }}</dd></div>
            @if($loan->decisionOfficer)
                <div><dt>Petugas keputusan</dt><dd>{{ $loan->decisionOfficer->name }} · {{ \App\Support\SchoolTime::display($loan->decided_at) }}</dd></div>
            @endif
            @if($loan->decision_note)
                <div><dt>Alasan penolakan</dt><dd>{{ $loan->decision_note }}</dd></div>
            @endif
        </dl>
        @can('use-catalog')
            <div class="operation-actions">
                @if (in_array($loan->status, ['pending', 'approved'], true))
                    <form method="post" action="{{ route('borrowings.cancel', $loan) }}">@csrf<button class="operation-secondary operation-danger" type="submit">Batalkan peminjaman</button></form>
                @endif
            </div>
        @endcan
    </section>
    @can('manage-borrowings')
        @include('borrowings.actions')
    @endcan
    <section class="operation-stack loan-units" aria-labelledby="loan-units-title">
        <h2 id="loan-units-title">Daftar unit</h2>
        @foreach($loan->items as $item)
            @include('borrowings.item')
        @endforeach
    </section>
    <section class="workspace-card operation-stack">
        <h2>Riwayat proses</h2>
        @forelse($history as $event)
            <div class="operation-history"><strong>{{ $event->event }}@if($event->details) · {{ $event->details }}@endif</strong><span>{{ $event->actor?->name ?? 'Akun tidak tersedia' }} · {{ \App\Support\SchoolTime::display($event->created_at) }}</span></div>
        @empty <p class="operation-meta">Belum ada aktivitas.</p>
        @endforelse
    </section>
@endsection
