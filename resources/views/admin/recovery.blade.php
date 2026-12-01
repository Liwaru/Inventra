@extends('layouts.workspace')
@section('title', 'Pulihkan data')

@section('workspace')
    <div class="operation-heading"><div><h1>Pulihkan data</h1><p>Pulihkan akun, unit inventaris, kategori atau jenis peralatan yang sudah dihapus.</p></div></div>
    <form method="get" class="workspace-card operation-filters">
        <x-field name="q" label="Cari nama atau kode" :value="request('q')" maxlength="120"/>
        <x-select name="jenis" label="Jenis data" :options="collect($entities)->map(fn ($entity) => $entity[1])" :value="request('jenis')" placeholder="Semua jenis"/>
        <button type="submit" class="inventra-button operation-button">Cari</button>
    </form>
    <div class="workspace-card operation-table-wrap">
        <table class="operation-table"><thead><tr><th>Jenis data</th><th>Nama atau kode</th><th>Dihapus pada</th><th>Pelaku</th><th>Alasan</th><th>Aksi</th></tr></thead>
            <tbody>
                @forelse($entries as ['kind' => $kind, 'record' => $record])
                    <tr>
                        <td>{{ $entities[$kind][1] }}</td><td>{{ $record->name ?? $record->code }}</td>
                        <td>{{ \App\Support\SchoolTime::display($record->deleted_at) }}</td><td>{{ $actors[$record->deleted_by] ?? 'Tidak tercatat' }}</td>
                        <td>{{ $record->delete_reason ?? '—' }}</td>
                        <td><div class="operation-actions">
                            <a class="operation-link" data-modal href="{{ route('recovery.detail', [$kind, $record->id]) }}">Detail</a>
                            <a class="operation-link" data-modal href="{{ route('recovery.detail', [$kind, $record->id]) }}#pulihkan">Pulihkan</a>
                        </div></td>
                    </tr>
                @empty <tr><td colspan="6">Tidak ada data terhapus yang cocok.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $entries->links() }}
@endsection
