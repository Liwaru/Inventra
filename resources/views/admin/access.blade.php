@extends('layouts.workspace')
@section('title', 'Hak akses')

@section('workspace')
    <div class="operation-heading"><div><h1>Hak akses</h1><p>Atur izin berdasarkan role. Izin yang terkunci mengikuti batas wewenang role.</p></div></div>
    <form class="operation-stack" method="post" action="{{ route('access.update') }}">
        @csrf @method('PUT')
        <input type="hidden" name="matrix" value="1">
        @foreach([
            'Inventaris dan klasifikasi' => ['Inventaris', 'Kategori dan jenis'],
            'Peminjaman dan pemeliharaan' => ['Katalog', 'Peminjaman', 'Kerusakan', 'Perbaikan'],
            'Laporan' => ['Laporan operasional', 'Laporan inventaris', 'Laporan'],
            'Administrasi' => ['Pengguna', 'Hak akses', 'Jadwal sesi', 'Pemulihan'],
        ] as $section => $modules)
            @php($columns = array_filter($rules, fn ($rule) => in_array($rule[0], $modules, true)))
            <section class="operation-stack access-section">
                <h2>{{ $section }}</h2>
                <div class="workspace-card operation-table-wrap">
                    <table class="operation-table access-table">
                        <thead><tr>
                            <th scope="col">Role</th>
                            @foreach($columns as [$module, $action])
                                <th scope="col"><span class="operation-meta access-action">{{ $module }}</span>{{ $action }}</th>
                            @endforeach
                        </tr></thead>
                        <tbody>
                            @foreach($roles as $role)
                                <tr>
                                    <th scope="row">{{ $role->label() }}</th>
                                    @foreach($columns as $ability => [$module, $action, $defaults, $eligible])
                                        @php($editable = in_array($role->value, $eligible ?? [], true))
                                        <td>
                                            <label class="access-option">
                                                <input type="checkbox" name="permissions[{{ $role->value }}][{{ $ability }}]" value="1"
                                                    aria-label="{{ $role->label() }} — {{ $module }}, {{ $action }}"
                                                    @checked($matrix->allowedFor($role->value, $ability)) @disabled(!$editable)>
                                                <span>{{ $editable ? (in_array($role->value, $defaults, true) ? 'Default aktif' : 'Default nonaktif') : 'Terkunci' }}</span>
                                            </label>
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @endforeach
        <div><button class="inventra-button operation-button" type="submit">Simpan perubahan</button></div>
    </form>
@endsection
