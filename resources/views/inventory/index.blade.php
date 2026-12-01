@extends('layouts.workspace')
@section('title', $catalog ? 'Katalog alat' : 'Inventaris')

@section('workspace')
    <div class="operation-heading">
        <div>
            <h1>{{ $catalog ? 'Katalog peralatan' : 'Inventaris peralatan' }}</h1>
            <p>{{ $catalog ? 'Temukan unit yang dapat dipinjam dan periksa kondisi serta lokasinya.' : 'Pantau setiap unit fisik melalui kode inventaris yang unik.' }}</p>
        </div>
        @can('manage-inventory') @can('add-inventory')<a class="inventra-button operation-button" data-modal href="{{ route('inventory.create') }}">Tambah peralatan</a>@endcan @endcan
        @if($catalog)<a class="inventra-button operation-button" href="{{ route('borrowings.cart') }}">Daftar Peminjaman ({{ count(session(\App\Http\Controllers\BorrowingController::CART, [])) }})</a>@endif
    </div>
    <form method="get" class="workspace-card operation-filters">
        <x-field name="q" label="Cari peralatan" :value="request('q')" placeholder="Nama, merek, atau kode" maxlength="120"/>
        <x-select name="category" label="Kategori" :options="$categories" :value="request('category')" placeholder="Semua kategori"/>
        <x-select name="condition" label="Kondisi" :options="\App\Models\EquipmentUnit::CONDITIONS" :value="request('condition')" placeholder="Semua kondisi"/>
        <x-select name="status" label="Ketersediaan" :options="$statuses" :value="request('status')" placeholder="Semua status"/>
        <button class="inventra-button operation-button" type="submit">Terapkan filter</button>
    </form>

    @if ($units->isEmpty())
        <div class="workspace-card operation-empty">
            <h2>Tidak ada peralatan untuk ditampilkan</h2>
            <p>{{ request()->hasAny(['q','category','condition','status']) ? 'Coba kata kunci atau filter lain.' : 'Unit peralatan akan muncul setelah dicatat oleh Admin.' }}</p>
        </div>
    @elseif ($catalog)
        <div class="catalog-grid">
            @foreach ($units as $unit)
                <article class="workspace-card catalog-item">
                    @include('inventory.photo', ['unit' => $unit])
                    <div class="catalog-copy">
                        <p class="operation-meta">{{ $unit->type->category->name }} · {{ $unit->code }}</p>
                        <h2>{{ $unit->type->name }}</h2>
                        <div class="operation-states">
                            <x-state :value="$unit->condition" :labels="\App\Models\EquipmentUnit::CONDITIONS"/>
                            <x-state :value="$unit->status" :labels="\App\Models\EquipmentUnit::STATUSES"/>
                        </div>
                        <div class="operation-actions">
                            <a class="operation-secondary" href="{{ route('catalog.show', $unit) }}">Lihat detail</a>
                            @include('inventory.cart-action')
                        </div>
                    </div>
                </article>
            @endforeach
        </div>
    @else
        <div class="workspace-card operation-table-wrap">
            <table class="operation-table">
                <thead><tr><th>Kode / Unit</th><th>Kategori</th><th>Lokasi</th><th>Kondisi</th><th>Ketersediaan</th><th>Aksi</th></tr></thead>
                <tbody>
                    @foreach($units as $unit)
                        <tr>
                            <td><strong>{{ $unit->type->name }}</strong><small>{{ $unit->code }}</small></td>
                            <td>{{ $unit->type->category->name }}</td><td>{{ $unit->location }}</td>
                            <td><x-state :value="$unit->condition" :labels="\App\Models\EquipmentUnit::CONDITIONS"/></td>
                            <td><x-state :value="$unit->status" :labels="\App\Models\EquipmentUnit::STATUSES"/></td>
                            <td><div class="operation-actions">
                                <a class="operation-link" href="{{ route('inventory.show', $unit) }}">Lihat detail</a>
                                @can('manage-inventory')
                                    @can('edit-inventory')<a class="operation-link" data-modal href="{{ route('inventory.edit', $unit) }}">Edit</a>@endcan
                                    @can('archive-inventory')<a class="operation-link operation-danger" data-modal href="{{ route('archive.confirm', ['inventaris', $unit->id]) }}">Hapus</a>@endcan
                                @endcan
                            </div></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
    {{ $units->links() }}
@endsection
