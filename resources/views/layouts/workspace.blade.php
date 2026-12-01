@extends('layouts.inventra')

@section('masthead', '')

@section('content')
    @php($account = auth()->user())
    <div class="workspace-shell">
        <aside class="workspace-sidebar">
            <a class="wordmark" href="{{ route($account->role->dashboardRoute()) }}" aria-label="Inventra — Dashboard {{ $account->role->label() }}">
                <img src="{{ asset('images/Inventra logo with royal blue wordmark.png') }}" alt="Inventra" width="1920" height="822">
            </a>
            <nav class="workspace-nav" aria-label="Navigasi Inventra">
                @can('view-inventory')
                    <x-workspace-link route="inventory.index" label="Inventaris" pattern="inventory.*" icon="m4 8 8-4 8 4v9l-8 4-8-4zM4 8l8 4 8-4m-8 4v9"/>
                @endcan
                @can('manage-inventory')
                    <x-workspace-link route="taxonomy.index" label="Kategori dan jenis" pattern="taxonomy.*" icon="M4 5h16v14H4zM4 10h16m-11 0v9"/>
                @endcan
                @can('manage-users')
                    <x-workspace-link route="users.index" label="Pengguna" pattern="users.*" icon="M16 20v-2a4 4 0 0 0-4-4H7a4 4 0 0 0-4 4v2m11-12a4 4 0 1 1-8 0 4 4 0 0 1 8 0m7 12v-2a4 4 0 0 0-3-4"/>
                @endcan
                @can('manage-access')
                    <x-workspace-link route="access.index" label="Hak akses" pattern="access.*" icon="M12 3l7 3v5c0 5-3 8-7 10-4-2-7-5-7-10V6zM9 12l2 2 4-4"/>
                @endcan
                @can('manage-school-sessions')
                    <x-workspace-link route="school-sessions.edit" label="Jadwal sesi" pattern="school-sessions.*" icon="M12 7v5l3 2m6-2a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/>
                @endcan
                @can('restore-data')
                    <x-workspace-link route="recovery.index" label="Pulihkan data" pattern="recovery.*" icon="M4 7v5h5m-5 0a8 8 0 1 1 2 6m6-12v6l3 2"/>
                @endcan
                @can('use-catalog')
                    <x-workspace-link route="catalog.index" label="Katalog alat" pattern="catalog.*" icon="M4 5h16v14H4zM8 9h8m-8 5h5"/>
                    <x-workspace-link route="borrowings.cart" :label="'Daftar Peminjaman ('.count(session(\App\Http\Controllers\BorrowingController::CART, [])).')'" pattern="borrowings.cart*" icon="M3 4h2l3 11h10l3-8H6m3 12h.01m8 0h.01"/>
                @endcan
                @yield('workspace-navigation')
                @includeIf('partials.operations-nav')
            </nav>
            <form class="workspace-logout" method="post" action="{{ route('logout') }}">
                @csrf
                <button type="submit">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M11 4H5a1 1 0 0 0-1 1v14a1 1 0 0 0 1 1h6m5-12 4 4-4 4m4-4H9"/></svg>
                    Keluar
                </button>
            </form>
        </aside>
        <div class="workspace-body">
            <header class="workspace-topbar">
                <p>Inventra <span aria-hidden="true">/</span> @yield('title')</p>
                <div class="workspace-profile">
                    <span class="workspace-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($account->name, 0, 1)) }}</span>
                    <div><strong>{{ $account->name }}</strong><span>{{ $account->role->label() }}</span></div>
                </div>
            </header>
            <main class="workspace-content">
                @if (session('status'))
                    <p class="operation-alert success" role="status">{{ session('status') }}</p>
                @endif
                @if ($errors->default->any())
                    <div class="operation-alert error" role="alert">
                        <strong>Periksa data yang Anda masukkan.</strong>
                        <ul>@foreach ($errors->default->all() as $message)<li>{{ $message }}</li>@endforeach</ul>
                    </div>
                @endif
                @yield('workspace')
            </main>
        </div>
    </div>
    <dialog class="operation-dialog workspace-dialog" data-workspace-dialog aria-labelledby="workspace-dialog-title">
        <div class="workspace-dialog-bar">
            <h2 id="workspace-dialog-title">Detail</h2>
            <button type="button" class="operation-secondary workspace-dialog-close" data-modal-close aria-label="Tutup dialog" autofocus>×</button>
        </div>
        <div class="workspace-dialog-body">
            <div data-modal-errors class="operation-alert error" role="alert" tabindex="-1" hidden></div>
            <div data-modal-body></div>
        </div>
    </dialog>
@endsection
