@extends('layouts.workspace')
@section('title', 'Detail peralatan')

@section('workspace')
    <a class="operation-link operation-back" href="{{ route($catalog ? 'catalog.index' : 'inventory.index') }}">← {{ $catalog ? 'Kembali ke katalog' : 'Kembali ke inventaris' }}</a>
    <div class="operation-heading">
        <div><h1>{{ $unit->type->name }}</h1><p>{{ $unit->code }} · {{ $unit->type->category->name }}</p></div>
        <div class="operation-actions">
            @if ($catalog)
                @include('inventory.cart-action')
            @endif
            @can('manage-inventory')
                @can('edit-inventory')
                    <a class="operation-secondary" data-modal href="{{ route('inventory.edit', $unit) }}">Edit peralatan</a>
                @endcan
                @can('archive-inventory')
                    <a class="operation-secondary operation-danger" data-modal href="{{ route('archive.confirm', ['inventaris', $unit->id]) }}">Hapus</a>
                @endcan
                @if($canDeactivate)
                    <form method="post" action="{{ route('inventory.deactivate', $unit) }}" data-confirm="deactivate-confirmation">
                        @csrf
                        <button class="operation-secondary operation-danger" type="submit">Nonaktifkan</button>
                    </form>
                @endif
            @endcan
        </div>
    </div>
    @if($canDeactivate)
        <dialog id="deactivate-confirmation" class="operation-dialog" aria-labelledby="deactivate-title">
            <form method="dialog" class="operation-stack">
                <h2 id="deactivate-title">Nonaktifkan unit {{ $unit->code }}?</h2>
                <p class="operation-meta">Unit ini akan keluar dari katalog. Riwayatnya tetap tersedia di inventaris.</p>
                <div class="operation-actions">
                    <button class="operation-secondary" value="cancel" autofocus>Batal</button>
                    <button class="inventra-button operation-button" value="confirm">Nonaktifkan unit</button>
                </div>
            </form>
        </dialog>
    @endif
    <div class="workspace-grid">
        <section class="workspace-card operation-stack">
            <h2>Informasi unit</h2>
            <dl class="operation-detail">
                <div><dt>Merek / model</dt><dd>{{ trim($unit->type->brand.' '.$unit->type->model) ?: '—' }}</dd></div>
                <div><dt>Nomor seri</dt><dd>{{ $unit->serial_number ?: '—' }}</dd></div>
                <div><dt>Lokasi penyimpanan</dt><dd>{{ $unit->location }}</dd></div>
                <div><dt>Tanggal pencatatan</dt><dd>{{ $unit->recorded_on->format('d/m/Y') }}</dd></div>
                <div><dt>Kondisi</dt><dd><x-state :value="$unit->condition" :labels="\App\Models\EquipmentUnit::CONDITIONS"/></dd></div>
                <div><dt>Ketersediaan</dt><dd><x-state :value="$unit->status" :labels="\App\Models\EquipmentUnit::STATUSES"/></dd></div>
                <div><dt>Deskripsi</dt><dd>{{ $unit->description ?: '—' }}</dd></div>
                @unless($catalog)<div><dt>Catatan</dt><dd>{{ $unit->notes ?: '—' }}</dd></div>@endunless
            </dl>
        </section>
        <section class="workspace-card operation-stack"><h2>Foto peralatan</h2>@include('inventory.photo')</section>
    </div>
    @unless($catalog)
        <section class="workspace-card operation-stack">
            <h2>Riwayat perubahan unit</h2>
            @forelse($history as $entry)
                <div class="operation-history"><strong>{{ $entry->event }}</strong><span>{{ $entry->actor?->name ?? 'Akun tidak tersedia' }} · {{ $entry->created_at->timezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB</span></div>
            @empty <p class="operation-meta">Belum ada riwayat perubahan.</p>
            @endforelse
        </section>
        @includeIf('inventory.history')
    @endunless
@endsection
