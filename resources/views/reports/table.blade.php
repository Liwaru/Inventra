<div class="workspace-card operation-table-wrap">
    <table class="operation-table report-table">
        <thead><tr>@foreach($headings as $heading)<th scope="col">{{ $heading }}</th>@endforeach</tr></thead>
        <tbody>
            @forelse($rows as $row)
                <tr>@foreach($row as $cell)<td>{{ $cell }}</td>@endforeach</tr>
            @empty
                <tr><td colspan="{{ count($headings) }}">Belum ada data untuk laporan ini.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
