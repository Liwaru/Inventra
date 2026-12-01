@extends('layouts.workspace')
@section('title', $unit->exists ? 'Edit peralatan' : 'Tambah peralatan')

@section('workspace')
    <a class="operation-link operation-back" href="{{ $unit->exists ? route('inventory.show', $unit) : route('inventory.index') }}">← Kembali</a>
    <div data-modal-content>
    <div class="operation-heading"><div><h1>{{ $unit->exists ? 'Edit peralatan' : 'Tambah peralatan' }}</h1><p>Gunakan satu kode inventaris untuk setiap unit fisik.</p></div></div>
    @if ($types->isEmpty())
        <div class="workspace-card operation-stack"><h2>Jenis peralatan diperlukan</h2><p>Tambahkan kategori dan jenis alat sebelum mencatat unit.</p><a class="operation-link" href="{{ route('taxonomy.index') }}">Kelola kategori dan jenis</a></div>
    @else
        <form class="workspace-card operation-stack" method="post" enctype="multipart/form-data" action="{{ $unit->exists ? route('inventory.update', $unit) : route('inventory.store') }}">
            @csrf
            @if($unit->exists) @method('PUT') @endif
            <div class="operation-form-grid">
                <x-select name="equipment_type_id" label="Jenis peralatan" :options="$types" :value="$unit->equipment_type_id" required/>
                <x-field name="code" label="Kode inventaris" :value="$unit->code" maxlength="40" required/>
                <x-field name="serial_number" label="Nomor seri" :value="$unit->serial_number" maxlength="120"/>
                <x-field name="location" label="Lokasi penyimpanan" :value="$unit->location" maxlength="120" required/>
                <x-select name="condition" label="Kondisi" :options="\App\Models\EquipmentUnit::CONDITIONS" :value="$unit->condition" required/>
                <x-field name="recorded_on" label="Tanggal pencatatan" type="date" :value="$unit->recorded_on?->format('Y-m-d')" required/>
                <x-field name="description" label="Deskripsi" type="textarea" rows="3" :value="$unit->description" maxlength="2500"/>
                <x-field name="notes" label="Catatan tambahan" type="textarea" rows="3" :value="$unit->notes" maxlength="2500"/>
                <x-field name="photo" label="Foto (JPEG, PNG atau WebP, maks. 4 MB)" type="file" accept="image/jpeg,image/png,image/webp"/>
            </div>
            <button class="inventra-button operation-button" type="submit">Simpan peralatan</button>
        </form>
    @endif
    </div>
@endsection
