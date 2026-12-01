@extends('layouts.workspace')
@section('title', 'Laporan')

@section('workspace')
    <div class="operation-heading">
        <div><h1>Laporan {{ \App\Http\Controllers\ReportController::REPORTS[$type] }}</h1><p>Gunakan filter untuk menelusuri data operasional yang tercatat.</p></div>
        @can('export-reports')
            <div class="operation-actions operation-no-print">
                @foreach(['print' => 'Cetak', 'pdf' => 'PDF', 'xlsx' => 'Excel', 'docx' => 'Word'] as $format => $label)
                    <a class="{{ $format === 'print' ? 'inventra-button operation-button' : 'operation-secondary' }}" href="{{ route('reports.index', array_merge(request()->except('page'), ['type' => $type, 'format' => $format])) }}">{{ $label }}</a>
                @endforeach
            </div>
        @endcan
    </div>
    <nav aria-label="Jenis laporan" class="operation-actions operation-back operation-no-print">
        @foreach($allowedReports as $key => $label)
            <a class="operation-secondary report-tab" href="{{ route('reports.index', ['type' => $key]) }}" @if($key === $type) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>
    <form method="get" class="workspace-card operation-filters operation-no-print">
        <input type="hidden" name="type" value="{{ $type }}">
        <x-field name="q" label="Cari peralatan" :value="request('q')" placeholder="Nama, merek, atau kode" maxlength="120"/>
        <x-select name="category" label="Kategori" :options="$categories" :value="request('category')" placeholder="Semua kategori"/>
        <x-select name="condition" label="Kondisi" :options="\App\Models\EquipmentUnit::CONDITIONS" :value="request('condition')" placeholder="Semua kondisi"/>
        <x-select name="status" label="Status" :options="$statuses" :value="request('status')" placeholder="Semua status"/>
        <x-field name="from" label="Dari tanggal" type="date" :value="request('from')"/>
        <x-field name="to" label="Sampai tanggal" type="date" :value="request('to')"/>
        @if(in_array($type, ['peminjaman','pengembalian','keterlambatan'], true))
            <x-select name="session" :label="$type === 'peminjaman' ? 'Sesi yang dicakup' : 'Sesi kembali'" :options="\App\Support\SchoolSchedule::LABELS" :value="request('session')" placeholder="Semua sesi"/>
        @endif
        <button class="inventra-button operation-button" type="submit">Terapkan filter</button>
    </form>
    <section class="workspace-card operation-stack operation-back" aria-label="Ringkasan laporan">
        <div class="operation-actions"><strong>Total hasil: {{ $total }}</strong>
            @if($type === 'peminjaman')<span>{{ $total }} pengajuan</span>@endif
            @if($distinctLoans !== null)<span>{{ $total }} unit · {{ $distinctLoans }} pengajuan</span>@endif
            @foreach($summary as $state => $count)
                <span class="operation-state">{{ $groupLabels[$state] ?? $state }} · {{ $count }}</span>
            @endforeach
        </div>
        <p class="operation-meta">Tanggal mengacu pada {{ [
            'recorded_on' => 'pencatatan unit', 'starts_at' => 'jadwal mulai', 'returned_at' => 'pengembalian aktual',
            'due_at' => 'jadwal kembali', 'reported_at' => 'pelaporan kerusakan', 'created_at' => 'pembuatan penugasan',
        ][$dateField] }}. Cetak dan ekspor mencakup semua hasil filter.</p>
    </section>
    @if($rows->isEmpty())
        <div class="workspace-card operation-empty"><h2>Belum ada data untuk laporan ini</h2><p>Sesuaikan filter atau periksa kembali setelah transaksi tercatat.</p></div>
    @else
        @include('reports.table')
    @endif
    {{ $results->links() }}
@endsection
