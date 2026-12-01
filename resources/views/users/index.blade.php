@extends('layouts.workspace')
@section('title', 'Pengguna')

@section('workspace')
    <div class="operation-heading"><div><h1>Pengguna</h1><p>Kelola profil dan role akun operasional.</p></div><a class="inventra-button operation-button" data-modal href="{{ route('users.create') }}">Tambah pengguna</a></div>
    <form class="workspace-card operation-filters" method="get">
        <x-field name="q" label="Cari pengguna" :value="request('q')" maxlength="100"/>
        <button class="inventra-button operation-button" type="submit">Cari</button>
    </form>
    <div class="workspace-card operation-table-wrap">
        <table class="operation-table"><thead><tr><th>Nama</th><th>Username</th><th>Role</th><th>Aksi</th></tr></thead><tbody>
            @forelse($users as $user)
                <tr><td>{{ $user->name }}</td><td>{{ $user->username ?? '—' }}</td><td>{{ $user->role?->label() ?? 'Belum ditetapkan' }}</td>
                    <td><div class="operation-actions">
                        <a class="operation-link" data-modal href="{{ route('users.show', $user) }}">Detail</a>
                        <a class="operation-link" data-modal href="{{ route('users.edit', $user) }}">Edit</a>
                        <a class="operation-link operation-danger" data-modal href="{{ route('archive.confirm', ['pengguna', $user->id]) }}">Hapus</a>
                    </div></td></tr>
            @empty <tr><td colspan="4">Belum ada pengguna yang cocok.</td></tr>
            @endforelse
        </tbody></table>
    </div>
    {{ $users->links() }}
@endsection
