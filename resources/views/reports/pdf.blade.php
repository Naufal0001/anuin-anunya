<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<style>
@page { margin: 28pt 30pt 44pt }
body { font: 9pt "DejaVu Sans", sans-serif; color: #182d42 }
h1 { font-size: 16pt; margin: 0 0 5pt }
table { margin-top: 12pt; border-collapse: collapse; width: 100%; table-layout: fixed; font-size: 8pt }
thead { display: table-header-group }
tr { page-break-inside: avoid }
td, th { padding: 5pt 3pt; text-align: right; border-bottom: 1px solid #cad5e2; overflow-wrap: break-word }
th { background: #173952; color: white; font-size: 7.5pt }
td:nth-child(-n+3), th:nth-child(-n+3) { text-align: left }
th:first-child, th:nth-child(3) { width: 8% }
th:nth-child(2) { width: 18% }
.total { background: #e2edf3; font-weight: bold }
</style>
</head>
<body>
@foreach($metadata as $line)
@if($loop->index === 1)<h1>{{ $line }}</h1>@else<div>{{ $line }}</div>@endif
@endforeach
<table>
<thead><tr>@foreach($headers as $label)<th>{{ $label }}</th>@endforeach</tr></thead>
<tbody>
<tr class="total">@foreach($totals as $value)<td>{{ $value }}</td>@endforeach</tr>
@foreach($data as $row)
<tr>@foreach($row as $value)<td>{{ $value }}</td>@endforeach</tr>
@endforeach
</tbody>
</table>
</body>
</html>
