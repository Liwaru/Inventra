@extends('layouts.workspace')
@section('title', 'Detail kerusakan')

@section('workspace')
    <a class="operation-link operation-back" href="{{ route('damage.index') }}">← Kembali ke kerusakan</a>
    <div class="operation-heading">
        <div><h1>Laporan kerusakan #{{ $report->id }}</h1><p>{{ $report->unit->type->name }} · {{ $report->unit->code }}</p></div>
        <x-state :value="$report->status" :labels="\App\Models\DamageReport::STATUSES"/>
    </div>
    <section class="workspace-card operation-stack">
        <h2>Rincian laporan</h2>
        <dl class="operation-detail">
            <div><dt>Jenis kerusakan</dt><dd>{{ $report->kind }}</dd></div>
            <div><dt>Pelapor dan tanggal laporan</dt><dd>{{ $report->reporter->name }} · {{ \App\Support\SchoolTime::display($report->reported_at) }}</dd></div>
            <div><dt>Deskripsi</dt><dd>{{ $report->description }}</dd></div>
            @if($report->borrowing)<div><dt>Peminjaman</dt><dd><a class="operation-link" href="{{ route('borrowings.show', $report->borrowing) }}">Peminjaman #{{ $report->borrowing->id }}</a></dd></div>@endif
            @if($report->inspected_at)
                <div><dt>Pemeriksa dan tanggal</dt><dd>{{ $report->inspector->name }} · {{ \App\Support\SchoolTime::display($report->inspected_at) }}</dd></div>
                <div><dt>Kondisi terverifikasi</dt><dd>{{ \App\Models\EquipmentUnit::CONDITIONS[$report->confirmed_condition] ?? '—' }}</dd></div>
                <div><dt>Hasil pemeriksaan</dt><dd>{{ $report->inspection_notes ?: '—' }}</dd></div>
            @endif
        </dl>
        @if($report->photo_path)
            <a class="operation-link" href="{{ route('damage.photo', $report) }}">Lihat foto bukti</a>
        @endif
    </section>
    @can('inspect-equipment')
        @if($report->status === 'reported')
            <form class="workspace-card operation-stack" method="post" action="{{ route('damage.inspect', [$report, 'start']) }}">
                @csrf <h2>Pemeriksaan petugas</h2>
                <button class="inventra-button operation-button" type="submit">Mulai pemeriksaan</button>
            </form>
        @elseif($report->status === 'inspection')
            <section class="workspace-card operation-stack">
                <h2>Hasil pemeriksaan</h2>
                <div class="operation-form-grid">
                    <form class="operation-stack" method="post" action="{{ route('damage.inspect', [$report, 'confirm']) }}">
                        @csrf
                        <x-select name="condition" label="Kondisi terverifikasi" :options="array_diff_key(\App\Models\EquipmentUnit::CONDITIONS, ['good' => true])" required/>
                        <x-field name="notes" label="Hasil pemeriksaan" type="textarea" prefix="confirm-" rows="2" required/>
                        <button class="inventra-button operation-button" type="submit">Konfirmasi kerusakan</button>
                    </form>
                    <form class="operation-stack" method="post" action="{{ route('damage.inspect', [$report, 'reject']) }}">
                        @csrf
                        <x-field name="notes" label="Alasan kerusakan tidak terbukti" type="textarea" prefix="reject-" rows="2" required/>
                        <button class="operation-secondary operation-danger" type="submit">Tolak laporan</button>
                    </form>
                </div>
            </section>
        @endif
    @endcan
    @can('manage-repairs')
        @if($report->status === 'confirmed' && $report->unit->status !== 'borrowed')
            <form class="workspace-card operation-stack" method="post" action="{{ route('repairs.store', $report) }}">
                @csrf <h2>Tugaskan tindak lanjut</h2>
                <x-select name="assignee_id" label="Penanggung jawab" :options="$assignees" required/>
                <x-field name="problem" label="Masalah yang perlu ditangani" type="textarea" rows="2" required/>
                <x-field name="notes" label="Catatan penugasan" type="textarea" rows="2"/>
                <button class="inventra-button operation-button" type="submit">Buat penugasan</button>
            </form>
        @endif
    @endcan
    @can('view-inventory')
        @if($report->repairs->isNotEmpty())
            <section class="workspace-card operation-stack">
                <h2>Perbaikan terkait</h2>
                @foreach($report->repairs as $repair)
                    <div class="operation-history"><a class="operation-link" href="{{ route('repairs.show', $repair) }}">Perbaikan #{{ $repair->id }}</a><span>{{ $repair->assignee->name }}</span><x-state :value="$repair->status" :labels="\App\Models\Repair::STATUSES"/></div>
                @endforeach
            </section>
        @endif
    @endcan
    @include('partials.activity', ['history' => $history])
@endsection
