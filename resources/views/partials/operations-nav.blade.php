<x-workspace-link route="borrowings.index" label="Peminjaman" :pattern="['borrowings.index','borrowings.show','borrowings.create']" icon="M5 4h14v16H5zM8 8h8m-8 4h8m-8 4h5"/>
<x-workspace-link route="damage.index" label="Kerusakan" pattern="damage.*" icon="m12 3 10 17H2zm0 6v5m0 2h.01"/>
@can('view-inventory')
    <x-workspace-link route="repairs.index" label="Perbaikan" pattern="repairs.*" icon="m15 4-4 4 1 4-7 7 2 2 7-7 4 1 4-4-5 1-2-2z"/>
@endcan
<x-workspace-link route="inbox.index" label="Notifikasi" pattern="inbox.*" icon="M5 17h14l-2-3V9a5 5 0 0 0-10 0v5zm5 3h4"/>
@can('view-reports')
    <x-workspace-link route="reports.index" label="Laporan" pattern="reports.*" icon="M4 20h16M6 16v-4m6 4V8m6 8V4"/>
@endcan
