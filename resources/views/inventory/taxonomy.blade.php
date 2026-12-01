@extends('layouts.workspace')
@section('title', 'Kategori dan jenis')

@section('workspace')
    <div class="operation-heading"><div><h1>Kategori dan jenis peralatan</h1><p>Kelompokkan unit berdasarkan kategori dan spesifikasinya.</p></div></div>
    <div class="workspace-grid">
        @foreach(['category' => ['Kategori', $categories, 'kategori'], 'type' => ['Jenis peralatan', $types, 'jenis']] as $panel => [$label, $records, $kind])
            <section class="workspace-card operation-stack">
                <div class="operation-heading">
                    <h2>{{ $label }}</h2>
                    @can('add-taxonomy')<a class="inventra-button operation-button" data-modal href="{{ route('taxonomy.index', ['panel' => $panel]) }}">Tambah {{ $kind }}</a>@endcan
                </div>
                @forelse($records as $row)
                    <div class="operation-history">
                        <div><strong>{{ $panel === 'type' ? $row->displayName() : $row->name }}</strong>
                            <span class="operation-meta"> · {{ $panel === 'type' ? $row->category->name.' · '.$row->units_count.' unit' : $row->types_count.' jenis' }}</span>
                        </div>
                        <div class="operation-actions">
                            @can('edit-taxonomy')<a class="operation-link" data-modal href="{{ route('taxonomy.index', [$panel => $row->id]) }}">Edit {{ $kind }}</a>@endcan
                            @can('archive-taxonomy')<a class="operation-link operation-danger" data-modal href="{{ route('archive.confirm', [$kind, $row->id]) }}">Hapus</a>@endcan
                        </div>
                    </div>
                @empty <p class="operation-meta">Belum ada {{ $kind }}.</p>
                @endforelse
            </section>
        @endforeach
    </div>
@endsection
