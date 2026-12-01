@extends('layouts.workspace')
@section('title', $single ? 'Ajukan peminjaman' : 'Daftar Peminjaman')

@section('workspace')
    <a class="operation-link operation-back" href="{{ route('catalog.index') }}">← Kembali ke katalog</a>
    <div class="operation-heading">
        <div><h1>{{ $single ? 'Ajukan peminjaman' : 'Daftar Peminjaman' }}</h1><p>{{ $units->count() }} unit dipilih. Satu jadwal berlaku untuk semua unit.</p></div>
    </div>

    @if ($units->isEmpty() && $missing === [])
        <div class="workspace-card operation-empty"><h2>Daftar peminjaman masih kosong</h2><p>Tambahkan alat dari katalog untuk memulai pengajuan.</p></div>
    @else
        <div class="workspace-grid borrowing-cart">
            <section class="workspace-card operation-stack">
                <h2>Unit yang akan dipinjam</h2>
                @foreach($units as $unit)
                    <div class="operation-history">
                        <div><strong>{{ $unit->type->name }}</strong><p class="operation-meta">{{ $unit->code }} · {{ $unit->type->category->name }}</p></div>
                        <div class="operation-actions">
                            <x-state :value="$unit->status" :labels="\App\Models\EquipmentUnit::STATUSES"/>
                            @unless($single)
                                <form method="post" action="{{ route('borrowings.cart.remove', $unit) }}">
                                    @csrf @method('DELETE')
                                    <button class="operation-secondary" type="submit" aria-label="Hapus {{ $unit->code }}">Hapus</button>
                                </form>
                            @endunless
                        </div>
                    </div>
                @endforeach
                @foreach($missing as $id)
                    <div class="operation-history">
                        <strong>Unit #{{ $id }} sudah tidak tersedia.</strong>
                        <form method="post" action="{{ route('borrowings.cart.remove', $id) }}">
                            @csrf @method('DELETE')
                            <button class="operation-secondary" type="submit">Hapus unit #{{ $id }}</button>
                        </form>
                    </div>
                @endforeach
            </section>
            @php($sessionOptions = collect($sessions)->map(fn ($hours, $number) => 'Sesi '.$number.' · '.$hours['start'].'–'.$hours['end']))
            <form method="post" action="{{ $single ? route('borrowings.store', $single) : route('borrowings.cart.submit') }}" class="workspace-card operation-stack" data-operation-submit data-school-sessions="{{ json_encode($sessions, JSON_THROW_ON_ERROR) }}">
                @csrf
                @unless($single)
                    @foreach($units as $unit)<input type="hidden" name="unit_ids[]" value="{{ $unit->id }}">@endforeach
                @endunless
                <h2>Jadwal dan keperluan</h2>
                <p class="operation-meta">Peminjam <strong>{{ auth()->user()->name }}</strong>. Semua waktu menggunakan WIB.</p>
                <x-field name="purpose" label="Keperluan peminjaman" type="textarea" rows="3" required maxlength="2500"/>
                <div class="operation-form-grid">
                    <x-field name="school_date" label="Tanggal peminjaman" type="date" :value="$today" :min="$today" required/>
                    <x-select name="start_session" label="Sesi mulai" :options="$sessionOptions" required/>
                    <x-select name="end_session" label="Sesi selesai (rencana kembali)" :options="$sessionOptions" required/>
                </div>
                <output class="operation-meta" data-session-preview for="start_session end_session" hidden></output>
                <x-field name="notes" label="Catatan tambahan" type="textarea" rows="3" maxlength="2500"/>
                <p class="operation-meta">Periksa jadwal dan seluruh unit sebelum mengirim satu pengajuan.</p>
                @if($missing !== [] || $units->contains(fn ($unit) => ! $unit->isAvailable()))
                    <p class="field-error">Hapus atau ganti unit yang tidak tersedia agar pengajuan dapat dikirim.</p>
                @endif
                <button class="inventra-button operation-button" type="submit" @disabled($missing !== [] || $units->contains(fn ($unit) => ! $unit->isAvailable()))>Konfirmasi Peminjaman</button>
            </form>
        </div>
    @endif
@endsection
