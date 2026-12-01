@extends('layouts.workspace')
@section('title', 'Perbaikan')

@section('workspace')
    <div class="operation-heading"><div><h1>Perbaikan peralatan</h1><p>Pantau penanggung jawab, tindakan, dan pemeriksaan kelayakan.</p></div></div>
    <form method="get" class="workspace-card operation-filters">
        <x-select name="status" label="Status perbaikan" :options="\App\Models\Repair::STATUSES" :value="request('status')" placeholder="Semua status"/>
        <button class="inventra-button operation-button" type="submit">Terapkan filter</button>
    </form>
    @if($repairs->isEmpty())
        <section class="workspace-card operation-empty"><h2>Belum ada perbaikan</h2><p>Tindak lanjut yang ditugaskan akan tampil di sini.</p></section>
    @else
        <div class="workspace-card operation-table-wrap"><table class="operation-table">
            <thead><tr><th>Unit</th><th>Penanggung jawab</th><th>Mulai</th><th>Selesai</th><th>Status</th><th>Aksi</th></tr></thead>
            <tbody>
                @foreach($repairs as $repair)
                    <tr><td><strong>{{ $repair->report->unit->type->name }}</strong><small>{{ $repair->report->unit->code }}</small></td>
                        <td>{{ $repair->assignee->name }}</td><td>{{ \App\Support\SchoolTime::display($repair->started_at) }}</td><td>{{ \App\Support\SchoolTime::display($repair->completed_at) }}</td>
                        <td><x-state :value="$repair->status" :labels="\App\Models\Repair::STATUSES"/></td>
                        <td><a class="operation-link" href="{{ route('repairs.show', $repair) }}">Lihat detail</a></td></tr>
                @endforeach
            </tbody>
        </table></div>
    @endif
    {{ $repairs->links() }}
@endsection
