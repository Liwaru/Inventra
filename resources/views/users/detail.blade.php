@extends('layouts.workspace')
@section('title', 'Detail pengguna')

@section('workspace')
    <a class="operation-link operation-back" href="{{ route('users.index') }}">Kembali ke pengguna</a>
    <div data-modal-content>
        <div class="operation-heading"><div><h1>Detail pengguna</h1><p>{{ $user->name }}</p></div></div>
        <section class="workspace-card">@include('users.details')</section>
    </div>
@endsection
