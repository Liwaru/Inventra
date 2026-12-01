@extends('layouts.workspace')
@section('title', $user->exists ? 'Edit pengguna' : 'Tambah pengguna')

@section('workspace')
    <a class="operation-link operation-back" href="{{ route('users.index') }}">← Kembali ke pengguna</a>
    <div data-modal-content>
    <div class="operation-heading"><div><h1>{{ $user->exists ? 'Edit pengguna' : 'Tambah pengguna' }}</h1></div></div>
    @if($user->isDemo())
        <div class="workspace-card operation-stack">
            <p>Akun demo dilindungi. Profil dan kredensial akun ini tidak dapat diedit.</p>
            @include('users.details')
        </div>
    @else
    <form class="workspace-card operation-stack" method="post" action="{{ $user->exists ? route('users.update', $user) : route('users.store') }}" data-operation-submit>
        @csrf
        @if($user->exists) @method('PUT') @endif
        <div class="operation-form-grid">
            <x-field name="name" label="Nama" :value="$user->name" required maxlength="255"/>
            <x-field name="username" label="Username" :value="$user->username" required maxlength="255"/>
            <x-field name="email" label="Email" type="email" :value="$user->email" required maxlength="255"/>
            <x-select name="role" label="Role" :options="$roles" :value="$user->role?->value" required/>
            <x-field name="password" :label="$user->exists ? 'Kata sandi baru (opsional)' : 'Kata sandi baru (minimal 12 karakter)'" type="password" autocomplete="new-password" :required="!$user->exists" minlength="12" maxlength="72"/>
            <x-field name="password_confirmation" label="Ulangi kata sandi baru" type="password" autocomplete="new-password" :required="!$user->exists" minlength="12" maxlength="72"/>
        </div>
        <button class="inventra-button operation-button" type="submit">Simpan pengguna</button>
    </form>
    @endif
    </div>
@endsection
