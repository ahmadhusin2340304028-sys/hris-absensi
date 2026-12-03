<div class="card-body border-bottom">
    <div class="row g-3">
        @foreach ($totals as [$label, $value])
            <div class="col-6 col-md-3">
                <div class="small text-muted-ink">{{ $label }}</div>
                <div class="fs-5 fw-semibold tnum">{{ is_int($value) ? number_format($value, 0, ',', '.') : $value }}</div>
            </div>
        @endforeach
    </div>
</div>

<div class="card-body border-bottom d-flex flex-wrap align-items-center justify-content-between gap-2">
    <span class="small text-muted-ink">Periode {{ $filters->periodLabel() }}</span>
    <div class="d-flex gap-2">
        <a href="{{ route('reports.export', ['format' => 'xlsx'] + $exportQuery) }}" class="btn btn-sm btn-outline-success"><i class="bi bi-file-earmark-excel me-1" aria-hidden="true"></i>Excel</a>
        <a href="{{ route('reports.export', ['format' => 'pdf'] + $exportQuery) }}" class="btn btn-sm btn-outline-danger"><i class="bi bi-file-earmark-pdf me-1" aria-hidden="true"></i>PDF</a>
    </div>
</div>

@php($numeric = $type->numericColumns())
<div class="table-responsive">
    <table class="table table-hover mb-0">
        <thead>
            <tr>
                @foreach ($type->headings() as $i => $heading)
                    <th scope="col" @class(['text-end' => in_array($i, $numeric, true)])>{{ $heading }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $row)
                <tr>
                    @foreach ($row as $i => $cell)
                        <td @class(['text-end tnum' => in_array($i, $numeric, true), 'tnum' => $i === 0 && $type->isDetail()])>{{ is_int($cell) ? number_format($cell, 0, ',', '.') : $cell }}</td>
                    @endforeach
                </tr>
            @empty
                <tr><td colspan="{{ count($type->headings()) }}"><x-empty-state title="Tidak ada data" text="Tidak ada catatan yang cocok dengan filter ini." icon="bi-file-earmark-bar-graph" /></td></tr>
            @endforelse
        </tbody>
    </table>
</div>

<div class="card-footer bg-white d-flex flex-wrap align-items-center justify-content-between gap-2">
    <span class="small text-muted-ink">{{ number_format($rows->total(), 0, ',', '.') }} baris</span>
    @if ($rows->hasPages())
        {{ $rows->links('pagination::bootstrap-5') }}
    @endif
</div>
