@extends('layouts.workspace')
@section('title', $restore ? 'Data terhapus' : 'Konfirmasi hapus')

@section('workspace')
    <a class="operation-link operation-back" href="{{ route($restore ? 'recovery.index' : $entities[$kind][3]) }}">Kembali</a>
    <div data-modal-content>
        <div class="operation-heading"><div><h1>{{ $restore ? 'Pulihkan data' : 'Hapus data' }}</h1><p>{{ $entities[$kind][1] }} · {{ $record->name ?? $record->code }}</p></div></div>
        @if($restore)
            <dl class="workspace-card operation-detail">
                <div><dt>Dihapus pada</dt><dd>{{ \App\Support\SchoolTime::display($record->deleted_at) }}</dd></div>
                <div><dt>Pelaku</dt><dd>{{ $actor?->name ?? 'Tidak tercatat' }}</dd></div>
                <div><dt>Alasan</dt><dd>{{ $record->delete_reason ?? '—' }}</dd></div>
                @if($kind === 'inventaris')
                    <div><dt>Jenis peralatan</dt><dd>{{ $record->type->displayName() }}</dd></div>
                @elseif($kind === 'jenis')
                    <div><dt>Kategori</dt><dd>{{ $record->category->name }}</dd></div>
                @elseif($kind === 'pengguna')
                    <div><dt>Username</dt><dd>{{ $record->username ?? '—' }}</dd></div>
                @endif
            </dl>
            <form id="pulihkan" class="workspace-card operation-stack" method="post" action="{{ route('recovery.restore', [$kind, $record->id]) }}">
                @csrf
                <p>Data akan kembali ke daftar aktif setelah relasi dan keunikannya diperiksa.</p>
                <button class="inventra-button operation-button" type="submit">Konfirmasi pulihkan</button>
            </form>
        @else
            <form class="workspace-card operation-stack" method="post" action="{{ route('archive.destroy', [$kind, $record->id]) }}">
                @csrf @method('DELETE')
                <p>Data akan dipindahkan ke menu Pulihkan data. Riwayat yang merujuk pada data ini tetap tersimpan.</p>
                @if($kind === 'pengguna' && $record->isDemo())<p class="operation-alert">Akun demo dilindungi.</p>@endif
                <x-field name="reason" label="Alasan penghapusan (opsional)" type="textarea" rows="3" maxlength="500"/>
                <button class="operation-secondary operation-danger" type="submit">Konfirmasi hapus</button>
            </form>
        @endif
    </div>
@endsection
