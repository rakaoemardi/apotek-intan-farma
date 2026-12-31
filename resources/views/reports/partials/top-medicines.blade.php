@pushOnce('styles', 'report-top-medicines')
<style>
    .top-medicine-row { display: grid; grid-template-columns: 2rem minmax(0,1fr) auto; align-items: center; gap: .8rem; }
    .top-medicine-rank { color: #65746d; font-size: .9rem; font-weight: 600; text-align: center; }
    .top-medicine-track { height: 6px; border-radius: 99px; background: #e1ede6; overflow: hidden; }
    .top-medicine-track span { display: block; height: 100%; background: #15966c; border-radius: inherit; }
    .top-medicine-value { text-align: right; min-width: 4rem; max-width: 8rem; overflow-wrap: anywhere; }
    .top-medicine-value strong { font-variant-numeric: tabular-nums; }
    @media (max-width: 575.98px) {
        .top-medicine-row { gap: .5rem; grid-template-columns: 1.5rem minmax(0,1fr) minmax(3rem,auto); }
    }
</style>
@endPushOnce

<section class="card border-0 shadow-sm mb-3 d-print-none" id="top-selling-medicines" aria-labelledby="top-medicines-title">
    <div class="card-body">
        <h5 class="fw-bold mb-1" id="top-medicines-title">Obat Paling Laris</h5>
        <p class="text-muted small mb-3">Hingga 10 obat dengan jumlah unit terjual terbanyak pada periode laporan.</p>
        @if(!$topMedicines)
            <p class="text-muted text-center py-4 mb-0">Belum ada obat terjual pada periode ini.</p>
        @else
            <ol class="list-group list-group-flush">
                @foreach($topMedicines as $medicine)
                    <li class="list-group-item px-0 py-3 top-medicine-row" data-medicine-id="{{ $medicine['id'] }}">
                        <span class="top-medicine-rank" aria-label="Peringkat {{ $loop->iteration }}">{{ $loop->iteration }}</span>
                        <div>
                            <div class="fw-semibold text-break">{{ $medicine['name'] }}</div>
                            @if($medicine['code'])
                                <small class="text-muted d-block text-break mb-1">{{ $medicine['code'] }}</small>
                            @endif
                            <div class="top-medicine-track mt-2" aria-hidden="true">
                                <span style="width: {{ $medicine['quantity'] / $topMedicines[0]['quantity'] * 100 }}%;"></span>
                            </div>
                        </div>
                        <div class="top-medicine-value">
                            <strong class="text-success d-block">{{ number_format($medicine['quantity'], 0, ',', '.') }}</strong>
                            <small class="text-muted">{{ $medicine['unit'] }}</small>
                        </div>
                    </li>
                @endforeach
            </ol>
        @endif
    </div>
</section>
