<table class="table table-bordered table-striped align-middle report-table">
    <thead>
        <tr>
            <th>No.</th>
            <th>Tanggal</th>
            <th>No. Nota</th>
            <th>Petugas</th>
            <th class="text-end">Jml. Unit</th>
            <th class="text-end">Penjualan</th>
            <th class="text-end">Modal</th>
            <th class="text-end">Laba Kotor</th>
        </tr>
    </thead>
    <tbody>
        @forelse($sales as $sale)
            @php
                $modal = round($sale->details->sum(fn ($line) => (float) $line->cost_price * $line->quantity), 2);
            @endphp
            <tr>
                <td>{{ ($printing ? 1 : $sales->firstItem()) + $loop->index }}</td>
                <td>{{ $sale->sold_at?->format('d/m/Y H:i') ?? '-' }}</td>
                <td class="text-break">
                    @if($printing)
                        {{ $sale->invoice_number }}
                    @else
                        <a href="{{ route('sales.show', $sale) }}">{{ $sale->invoice_number }}</a>
                    @endif
                </td>
                <td>{{ $sale->user?->name ?? ('Petugas #'.$sale->user_id) }}</td>
                <td class="text-end">{{ number_format($sale->details->sum('quantity'), 0, ',', '.') }}</td>
                <td class="text-end">{{ number_format($sale->total, 2, ',', '.') }}</td>
                <td class="text-end">{{ number_format($modal, 2, ',', '.') }}</td>
                <td class="text-end">{{ number_format($sale->total - $modal, 2, ',', '.') }}</td>
            </tr>
        @empty
            <tr><td colspan="8" class="text-center">Tidak ada transaksi pada periode ini.</td></tr>
        @endforelse
    </tbody>
</table>
