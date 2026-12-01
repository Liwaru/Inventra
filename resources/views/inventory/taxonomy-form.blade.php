@extends('layouts.workspace')
@php($title = ($record->exists ? 'Edit ' : 'Tambah ').($panel === 'category' ? 'kategori' : 'jenis peralatan'))
@section('title', $title)

@section('workspace')
    <a class="operation-link operation-back" href="{{ route('taxonomy.index') }}">Kembali ke kategori dan jenis</a>
    <div data-modal-content>
        <div class="operation-heading"><h1>{{ $title }}</h1></div>
        @if($panel === 'type' && $categories->isEmpty())
            <p class="workspace-card">Tambahkan kategori sebelum mencatat jenis peralatan.</p>
        @else
            <form class="workspace-card operation-stack" method="post"
                action="{{ $record->exists ? route('taxonomy.'.$panel.'.update', $record) : route('taxonomy.'.$panel.'.store') }}">
                @csrf
                @if($record->exists) @method('PUT') @endif
                @if($panel === 'category')
                    <x-field name="name" label="Nama kategori" bag="category" prefix="category-" :value="$record->name" maxlength="100" required/>
                @else
                    <x-select name="category_id" label="Kategori jenis" bag="type" prefix="type-" :options="$categories" :value="$record->category_id" required/>
                    <x-field name="name" label="Nama jenis" bag="type" prefix="type-" :value="$record->name" maxlength="120" required/>
                    <div class="operation-form-grid">
                        <x-field name="brand" label="Merek" bag="type" prefix="type-" :value="$record->brand" maxlength="80"/>
                        <x-field name="model" label="Model atau tipe" bag="type" prefix="type-" :value="$record->model" maxlength="80"/>
                    </div>
                @endif
                <button class="inventra-button operation-button" type="submit">Simpan {{ $panel === 'category' ? 'kategori' : 'jenis' }}</button>
            </form>
        @endif
    </div>
@endsection
