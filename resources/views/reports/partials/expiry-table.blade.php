<table class="table table-bordered table-striped align-middle report-table">
    <thead>
        <tr>
            <th>No.</th>
            <th>Kode Obat</th>
            <th>Nama Obat</th>
            <th>Batch</th>
            <th>Tanggal Masuk</th>
            <th>Kedaluwarsa</th>
            <th class="text-end">Stok Tersisa</th>
            <th class="text-end">Nilai Modal (Rp)</th>
            <th>Status</th>
        </tr>
    </thead>
    <tbody>
        @forelse($batches as $batch)
            @php
                $expiryDate = $batch->expiry_date?->toDateString();
            @endphp
            <tr>
                <td>{{ ($printing ? 1 : $batches->firstItem()) + $loop->index }}</td>
                <td>{{ $batch->medicine?->medicine_code ?? '-' }}</td>
                <td>{{ $batch->medicine?->name ?? ('Obat #'.$batch->medicine_id) }}</td>
                <td>{{ $batch->batch_number }}</td>
                <td>{{ $batch->received_date?->format('d/m/Y') ?? '-' }}</td>
                <td>{{ $batch->expiry_date?->format('d/m/Y') ?? '-' }}</td>
                <td class="text-end">{{ number_format($batch->remaining_quantity, 0, ',', '.') }}
                    {{ $batch->medicine?->unit }}</td>
                <td class="text-end">{{ number_format($batch->remaining_quantity * (float) $batch->purchase_price, 2, ',', '.') }}</td>
                <td>
                    @if(!$expiryDate)
                        <span class="badge bg-secondary">Tidak diketahui</span>
                    @elseif($expiryDate < $today)
                        <span class="badge bg-danger">Kedaluwarsa</span>
                    @elseif($expiryDate <= $limit)
                        <span class="badge bg-warning text-dark">Segera kedaluwarsa</span>
                    @else
                        <span class="badge bg-success">Aman</span>
                    @endif
                </td>
            </tr>
        @empty
            <tr><td colspan="9" class="text-center">Tidak ada stok yang sesuai dengan filter.</td></tr>
        @endforelse
    </tbody>
</table>
