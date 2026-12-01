@extends('layouts.workspace')
@section('title', 'Laporkan kerusakan')

@section('workspace')
    <a class="operation-link operation-back" href="{{ $loan ? route('borrowings.show', $loan) : route('damage.index') }}">← Kembali</a>
    <div class="operation-heading"><div><h1>Laporkan kerusakan</h1><p>Jelaskan kerusakan yang terlihat. Waktu laporan dicatat otomatis.</p></div></div>
    <form class="workspace-card operation-stack" action="{{ route('damage.store') }}" method="post" enctype="multipart/form-data">
        @csrf
        @if($loan)
            <input type="hidden" name="borrowing_id" value="{{ $loan->id }}">
            <p class="operation-meta">Peminjaman #{{ $loan->id }}</p>
        @endif
        <x-select name="equipment_unit_id" label="Unit terkait" :options="$units" :value="request('equipment_unit', $units->count() === 1 ? $units->keys()->first() : null)" required/>
        <x-field name="kind" label="Jenis kerusakan" required maxlength="100"/>
        <x-field name="description" label="Deskripsi kerusakan" type="textarea" rows="4" required maxlength="3500"/>
        <x-field name="photo" label="Foto bukti (opsional, maks. 4 MB)" type="file" accept="image/jpeg,image/png,image/webp"/>
        <button class="inventra-button operation-button" type="submit">Kirim laporan</button>
    </form>
@endsection
