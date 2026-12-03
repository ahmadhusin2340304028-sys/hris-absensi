<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>{{ $type->title() }}</title>
    <style>
        @page { margin: 28px 30px; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 9px; color: #15221e; }
        h1 { font-size: 15px; margin: 0 0 2px; }
        .muted { color: #5b6b66; }
        .meta { margin: 6px 0 10px; line-height: 1.5; }
        .totals { width: 100%; margin: 8px 0 12px; border-collapse: collapse; }
        .totals td { padding: 4px 8px; border: 1px solid #d3ddd9; background: #f6f9f8; }
        .totals .value { font-size: 12px; font-weight: bold; }
        table.data { width: 100%; border-collapse: collapse; }
        table.data th { background: #0e5a4b; color: #fff; text-align: left; padding: 5px 6px; font-size: 8.5px; }
        table.data td { padding: 4px 6px; border-bottom: 1px solid #d3ddd9; vertical-align: top; }
        table.data tr:nth-child(even) td { background: #f6f9f8; }
        .num { text-align: right; }
        .footer { margin-top: 12px; font-size: 8px; color: #5b6b66; }
    </style>
</head>
<body>
    @php($numeric = $type->numericColumns())

    <h1>{{ $type->title() }}</h1>
    <div class="muted">{{ config('app.name') }}</div>

    <div class="meta">
        <div>Periode: <strong>{{ $filters->periodLabel() }}</strong></div>
        @if ($departmentName)<div>Departemen: {{ $departmentName }}</div>@endif
        @if ($employeeName)<div>Karyawan: {{ $employeeName }}</div>@endif
        @if ($filters->search !== '')<div>Kata kunci: {{ $filters->search }}</div>@endif
        @if ($filters->status)<div>Jenis: {{ ['absent' => 'Alpha', 'leave' => 'Cuti', 'permission' => 'Izin', 'sick' => 'Sakit'][$filters->status] ?? $filters->status }}</div>@endif
    </div>

    <table class="totals">
        <tr>
            @foreach ($totals as [$label, $value])
                <td><div class="muted">{{ $label }}</div><div class="value">{{ is_int($value) ? number_format($value, 0, ',', '.') : $value }}</div></td>
            @endforeach
        </tr>
    </table>

    <table class="data">
        <thead>
            <tr>
                @foreach ($type->headings() as $i => $heading)
                    <th @class(['num' => in_array($i, $numeric, true)])>{{ $heading }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $row)
                <tr>
                    @foreach ($row as $i => $cell)
                        <td @class(['num' => in_array($i, $numeric, true)])>{{ is_int($cell) ? number_format($cell, 0, ',', '.') : $cell }}</td>
                    @endforeach
                </tr>
            @empty
                <tr><td colspan="{{ count($type->headings()) }}" class="muted">Tidak ada data pada periode ini.</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="footer">Dicetak oleh {{ $generatedBy }} pada {{ now()->translatedFormat('d M Y H:i') }} &middot; {{ $rows->count() }} baris</div>
</body>
</html>
