@extends('layouts.workspace')
@section('title', 'Peminjaman')

@section('workspace')
    <div class="operation-heading">
        <div><h1>{{ auth()->user()->can('use-catalog') ? 'Peminjaman saya' : 'Peminjaman peralatan' }}</h1><p>Pantau permintaan, serah terima, pengembalian, dan jadwal peralatan.</p></div>
        @can('use-catalog')<a class="inventra-button operation-button" href="{{ route('catalog.index') }}">Buka katalog</a>@endcan
    </div>
    <form method="get" class="workspace-card operation-filters">
        <x-field name="school_date" label="Tanggal jadwal kembali" type="date" :value="request('school_date')"/>
        <x-select name="session" label="Sesi yang dicakup" :options="\App\Support\SchoolSchedule::LABELS" :value="request('session')" placeholder="Semua sesi"/>
        <x-select name="end_session" label="Sesi kembali" :options="\App\Support\SchoolSchedule::LABELS" :value="request('end_session')" placeholder="Semua sesi"/>
        <x-select name="status" label="Status peminjaman" :options="\App\Models\Borrowing::DISPLAY_STATUSES" :value="request('status')" placeholder="Semua status"/>
        <x-select name="late" label="Keterlambatan" :options="[1 => 'Terlambat']" :value="request('late')" placeholder="Semua jadwal"/>
        <button class="inventra-button operation-button" type="submit">Terapkan filter</button>
    </form>
    @include('borrowings.table', ['loans' => $loans])
    {{ $loans->links() }}
@endsection
