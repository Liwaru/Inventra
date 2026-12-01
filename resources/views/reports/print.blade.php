@extends('layouts.workspace')
@section('title', 'Cetak laporan')

@section('workspace')
    <div class="operation-heading">
        <div class="operation-stack">
            <h1>{{ $metadata[0] }}</h1>
            @foreach(array_slice($metadata, 1) as $line)<p>{{ $line }}</p>@endforeach
        </div>
        <div class="operation-actions operation-no-print">
            <a class="operation-secondary" href="{{ route('reports.index', request()->except('format', 'page')) }}">Kembali</a>
            <button class="inventra-button operation-button" data-print type="button">Cetak laporan</button>
        </div>
    </div>
    @include('reports.table')
@endsection
