@extends('layouts.workspace')
@section('title', 'Detail perbaikan')

@section('workspace')
    <a class="operation-link operation-back" href="{{ route('repairs.index') }}">← Kembali ke perbaikan</a>
    <div class="operation-heading">
        <div><h1>Perbaikan #{{ $repair->id }}</h1><p>{{ $repair->report->unit->type->name }} · {{ $repair->report->unit->code }}</p></div>
        <x-state :value="$repair->status" :labels="\App\Models\Repair::STATUSES"/>
    </div>
    <section class="workspace-card operation-stack">
        <h2>Rincian tindak lanjut</h2>
        <dl class="operation-detail">
            <div><dt>Laporan terkait</dt><dd><a class="operation-link" href="{{ route('damage.show', $repair->report) }}">Laporan #{{ $repair->report->id }}</a></dd></div>
            <div><dt>Penanggung jawab</dt><dd>{{ $repair->assignee->name }}</dd></div>
            <div><dt>Masalah</dt><dd>{{ $repair->problem }}</dd></div>
            <div><dt>Tindakan perbaikan</dt><dd>{{ $repair->work_done ?: '—' }}</dd></div>
            <div><dt>Tanggal mulai</dt><dd>{{ \App\Support\SchoolTime::display($repair->started_at) }}</dd></div>
            <div><dt>Tanggal selesai</dt><dd>{{ \App\Support\SchoolTime::display($repair->completed_at) }}</dd></div>
            <div><dt>Catatan</dt><dd>{{ $repair->notes ?: '—' }}</dd></div>
            <div><dt>Biaya tercatat</dt><dd>{{ $repair->cost === null ? '—' : 'Rp '.number_format((float) $repair->cost, 2, ',', '.') }}</dd></div>
            @if($repair->inspector)
                <div><dt>Pemeriksa</dt><dd>{{ $repair->inspector->name }} · {{ \App\Support\SchoolTime::display($repair->inspected_at) }}</dd></div>
                <div><dt>Hasil pemeriksaan</dt><dd>{{ $repair->inspection_notes }}</dd></div>
            @endif
        </dl>
    </section>
    @can('manage-repairs')
        @if(in_array($repair->status, ['waiting','repairing'], true))
            <form class="workspace-card operation-stack" method="post" action="{{ route('repairs.advance', [$repair, 'assign']) }}">
                @csrf <h2>Ubah penugasan</h2>
                <x-select name="assignee_id" label="Penanggung jawab" :options="$assignees" :value="$repair->assignee_id" required/>
                <button class="operation-secondary" type="submit">Simpan penugasan</button>
            </form>
        @endif
        @if($repair->status === 'waiting')
            <form class="workspace-card operation-stack" method="post" action="{{ route('repairs.advance', [$repair, 'start']) }}">
                @csrf <h2>Mulai tindak lanjut</h2><button class="inventra-button operation-button" type="submit">Mulai perbaikan</button>
            </form>
        @elseif($repair->status === 'repairing')
            <form class="workspace-card operation-stack" method="post" action="{{ route('repairs.advance', [$repair, 'submit']) }}">
                @csrf <h2>Ajukan pemeriksaan kelayakan</h2>
                <x-field name="work_done" label="Tindakan perbaikan" type="textarea" :value="$repair->work_done" required rows="3"/>
                <x-field name="notes" label="Catatan perbaikan" type="textarea" :value="$repair->notes" rows="2"/>
                <x-field name="cost" label="Biaya aktual (opsional)" type="number" min="0" step="0.01" :value="$repair->cost"/>
                <button class="inventra-button operation-button" type="submit">Ajukan pemeriksaan</button>
            </form>
        @endif
    @endcan
    @can('inspect-equipment')
        @if($repair->status === 'inspection')
            <form class="workspace-card operation-stack" method="post" action="{{ route('repairs.advance', [$repair, 'pass']) }}">
                @csrf <h2>Pemeriksaan kelayakan petugas</h2>
                <x-field name="inspection_notes" label="Hasil pemeriksaan kelayakan" type="textarea" rows="3" required/>
                <div class="operation-actions">
                    <button class="inventra-button operation-button" type="submit">Layak digunakan</button>
                    <button class="operation-secondary" type="submit" formaction="{{ route('repairs.advance', [$repair, 'fail']) }}">Belum layak</button>
                    <button class="operation-secondary operation-danger" type="submit" formaction="{{ route('repairs.advance', [$repair, 'irreparable']) }}">Tidak dapat diperbaiki</button>
                </div>
            </form>
        @endif
    @endcan
    @include('partials.activity', ['history' => $history])
@endsection
