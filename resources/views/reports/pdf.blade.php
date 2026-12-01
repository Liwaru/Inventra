<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>{{ $metadata[0] }}</title>
    <style>
        @page { margin: 26pt 30pt; }
        body { font: 9pt "DejaVu Sans", sans-serif; color: #152347; }
        h1 { margin: 0 0 10pt; color: #2455C7; font-size: 19pt; }
        p { margin: 0 0 6pt; }
        table { width: 100%; border-collapse: collapse; table-layout: fixed; margin-top: 14pt; }
        thead { display: table-header-group; }
        th, td { border: 1px solid #dce5f4; padding: 5pt; text-align: left; vertical-align: top; overflow-wrap: break-word; }
        th { background: #2455C7; color: #fff; }
        td { white-space: pre-line; }
        tbody tr:nth-child(even) { background: #f5f7fc; }
    </style>
</head>
<body>
    <h1>{{ $metadata[0] }}</h1>
    @foreach(array_slice($metadata, 1) as $line)<p>{{ $line }}</p>@endforeach
    <table>
        <thead><tr>@foreach($headings as $heading)<th>{{ $heading }}</th>@endforeach</tr></thead>
        <tbody>
            @forelse($rows as $row)
                <tr>@foreach($row as $cell)<td>{{ $cell }}</td>@endforeach</tr>
            @empty <tr><td colspan="{{ count($headings) }}">Belum ada data untuk laporan ini.</td></tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
