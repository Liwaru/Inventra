@extends('layouts.workspace')
@section('title', 'Laporan kerusakan')

@section('workspace')
    <div class="operation-heading">
        <div><h1>Laporan kerusakan</h1><p>Pantau laporan, hasil pemeriksaan, dan tindak lanjut setiap unit.</p></div>
        @can('manage-borrowings')<a class="inventra-button operation-button" href="{{ route('damage.create') }}">Catat kerusakan</a>@endcan
        @can('use-catalog')<a class="operation-secondary" href="{{ route('borrowings.index') }}">Lapor dari peminjaman</a>@endcan
    </div>
    <form method="get" class="workspace-card operation-filters">
        <x-select name="status" label="Status laporan" :options="\App\Models\DamageReport::STATUSES" :value="request('status')" placeholder="Semua status"/>
        <button class="inventra-button operation-button" type="submit">Terapkan filter</button>
    </form>
    @if($reports->isEmpty())
        <section class="workspace-card operation-empty"><h2>Belum ada laporan kerusakan</h2><p>Laporan yang sesuai dengan filter akan tampil di sini.</p></section>
    @else
        <div class="workspace-card operation-table-wrap"><table class="operation-table">
            <thead><tr><th>Unit</th><th>Jenis kerusakan</th><th>Pelapor</th><th>Tanggal laporan</th><th>Status</th><th>Aksi</th></tr></thead>
            <tbody>
                @foreach($reports as $report)
                    <tr><td><strong>{{ $report->unit->type->name }}</strong><small>{{ $report->unit->code }}</small></td><td>{{ $report->kind }}</td>
                        <td>{{ $report->reporter->name }}</td><td>{{ \App\Support\SchoolTime::display($report->reported_at) }}</td>
                        <td><x-state :value="$report->status" :labels="\App\Models\DamageReport::STATUSES"/></td>
                        <td><a class="operation-link" href="{{ route('damage.show', $report) }}">Lihat detail</a></td></tr>
                @endforeach
            </tbody>
        </table></div>
    @endif
    {{ $reports->links() }}
@endsection
