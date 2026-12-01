@if ($loans->isEmpty())
    <div class="workspace-card operation-empty"><h2>Belum ada peminjaman yang cocok</h2><p>Permintaan dan transaksi yang tercatat akan tampil di sini.</p></div>
@else
    <div class="workspace-card operation-table-wrap">
        <table class="operation-table">
            <thead><tr><th>Peminjaman</th><th>Peminjam</th><th>Mulai</th><th>Batas kembali</th><th>Status</th><th>Aksi</th></tr></thead>
            <tbody>
                @foreach($loans as $loan)
                    <tr>
                        <td>
                            <strong>#{{ $loan->id }} · {{ $loan->items->count() }} unit</strong>
                            @if($range = \App\Support\SchoolSchedule::rangeLabel($loan))<small>{{ $range }}</small>@endif
                            <small>{{ $loan->items->pluck('unit.code')->implode(', ') }}</small>
                        </td>
                        <td>{{ $loan->borrower->name }}</td><td>{{ \App\Support\SchoolSchedule::startLabel($loan) }}</td><td>{{ \App\Support\SchoolSchedule::dueLabel($loan) }}</td>
                        <td>@include('borrowings.status')</td>
                        <td><a class="operation-link" href="{{ route('borrowings.show', $loan) }}">Lihat detail</a></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
