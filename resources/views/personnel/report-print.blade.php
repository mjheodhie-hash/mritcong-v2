<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>MRITCONG report</title>
<style>
@page { size: A4 landscape; margin: 10mm; }
body { font: 12px Arial, sans-serif; color: #17241b; margin: 24px; }
h1 { color: #032902; font-size: 22px; margin: 0 0 8px; }
dl { display: grid; grid-template-columns: max-content 1fr; gap: 3px 14px; margin: 14px 0; }
dt { font-weight: bold; } dd { margin: 0; overflow-wrap: anywhere; }
table { width: 100%; border-collapse: collapse; table-layout: fixed; font-size: 10px; }
th, td { border: 1px solid #bbc8bc; padding: 4px; text-align: left; vertical-align: top; overflow-wrap: anywhere; }
th { background: #e9f1e5; } tr { break-inside: avoid; } thead { display: table-header-group; }
@media print { body { margin: 0; } .no-print { display: none; } }
@media screen { .table-wrap { overflow-x: auto; } table { min-width: 960px; } }
</style></head><body>
<p class="no-print">Private report. Use your browser’s Print command (Ctrl+P) and choose Save as PDF or your printer. Landscape layout is recommended. Do not distribute personal records without authorization.</p>
<h1>MRITCONG | {{ $context['Report'] }}</h1>
<dl>
@foreach ($context as $key => $value)
<dt>{{ $key }}</dt><dd>{{ $value }}</dd>
@endforeach
</dl>
@if ($schools)
<p>Approved active slots only; not checked in does not establish final absence. Faculty roles are identified roles only.</p>
@endif
<div class="table-wrap"><table><thead><tr>
@foreach ($headers as $heading)
<th scope="col">{{ $heading }}</th>
@endforeach
</tr></thead><tbody>
@foreach ($values as $row)
<tr>
@foreach ($row as $index => $value)
<td>{{ $index === ($schools ? 5 : 9) ? number_format($value, 2, '.', '') : $value }}</td>
@endforeach
</tr>
@endforeach
</tbody></table></div>
@if (count($values) === 0)
<p>No matching records.</p>
@endif
</body></html>
