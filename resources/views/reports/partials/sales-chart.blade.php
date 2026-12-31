@php
    $points = $chart['points'];
    $values = array_column($points, 'revenue');
    $maximum = max([0, ...$values]);
    $minimum = min([0, ...$values]);
    $span = $maximum - $minimum ?: 1;
    $zero = $maximum === 0 && $minimum === 0 ? 100 : $maximum / $span * 100;
    $money = fn ($amount) => 'Rp '.number_format($amount, floor($amount) == $amount ? 0 : 2, ',', '.');
    $formatValue = fn ($amount) => number_format($amount, 0, ',', '.');
    $selected = array_key_last(array_filter($points, fn ($point) => $point['transactions'] > 0)) ?? array_key_last($points);
@endphp

@push('styles')
<style>
    .sales-chart { --plot-height: 210px; --zero-position: 1; }
    .sales-chart-panel { display: flex; align-items: flex-start; gap: .65rem; min-width: 0; }
    .sales-chart-axis { position: relative; height: var(--plot-height); flex: 0 0 auto; width: 5.5rem; font-size: .72rem; color: #52645d; }
    .sales-chart-axis span { position: absolute; right: 0; overflow-wrap: anywhere; text-align: right; transform: translateY(-50%); max-width: 100%; }
    .sales-chart-axis [data-axis-min] { bottom: 0; transform: translateY(50%); }
    .sales-chart-axis [data-axis-max] { top: 0; }
    .sales-chart-scroll { overflow-x: auto; min-width: 0; flex: 1; padding: 0 2px 8px; }
    .sales-chart-plot { display: grid; grid-auto-flow: column; grid-auto-columns: minmax(40px, 1fr); position: relative; gap: 4px; min-width: 100%; width: max-content; }
    .sales-chart-plot::before { content: ''; position: absolute; inset: 0 0 auto; height: var(--plot-height); pointer-events: none; background: repeating-linear-gradient(to bottom, #e4ebe7 0, #e4ebe7 1px, transparent 1px, transparent 25%); border-bottom: 1px solid #e4ebe7; }
    .sales-chart-plot::after { content: ''; position: absolute; inset: auto 0; top: calc(var(--plot-height) * var(--zero-position)); border-top: 1px solid #798d83; pointer-events: none; }
    .sales-chart-bar { position: relative; border: 0; background: transparent; padding: 0; display: flex; flex-direction: column; align-items: center; min-width: 0; color: #40584d; cursor: pointer; }
    .sales-chart-bar:focus-visible { outline: 2px solid #087f5b; outline-offset: -2px; border-radius: 4px; }
    .sales-chart-track { position: relative; height: var(--plot-height); width: 100%; }
    .sales-chart-segment { position: absolute; left: 19%; right: 19%; min-height: 0; background: #15966c; border-radius: 4px 4px 0 0; transition: top .15s, height .15s; }
    .sales-chart-bar[data-negative="true"] .sales-chart-segment { background: #b44948; border-radius: 0 0 4px 4px; }
    .sales-chart-bar:hover .sales-chart-segment, .sales-chart-bar[aria-pressed="true"] .sales-chart-segment { background: #c78118; }
    .sales-chart-bar[aria-pressed="true"] .sales-chart-label { color: #075c43; font-weight: 700; }
    .sales-chart-label { display: block; font-size: .7rem; white-space: nowrap; padding: .45rem .1rem 0; }
    .sales-chart-plot[data-period="bulan"], .sales-chart-plot[data-period="kelompok tahun"] { grid-auto-columns: minmax(60px, 1fr); }
    .sales-chart-selection { background: #f1f8f4; border-radius: 8px; padding: .8rem 1rem; }
    .sales-chart-selection strong { overflow-wrap: anywhere; }
    @media (max-width: 575.98px) {
        .sales-chart { --plot-height: 170px; }
        .sales-chart-axis { width: 4.5rem; }
        .sales-chart-panel { gap: .35rem; }
        .sales-chart-plot { grid-auto-columns: minmax(44px, 1fr); }
        .sales-chart-plot[data-period="bulan"], .sales-chart-plot[data-period="kelompok tahun"] { grid-auto-columns: minmax(64px, 1fr); }
    }
    @media (prefers-reduced-motion: reduce) { .sales-chart-segment { transition: none; } }
</style>
@endpush

<section class="card border-0 shadow-sm mb-3 d-print-none sales-chart" id="sales-report-chart" aria-labelledby="sales-chart-title">
    <div class="card-body">
        <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-4">
            <div>
                <h5 class="fw-bold mb-1" id="sales-chart-title">Grafik Penjualan</h5>
                @if($points)
                    <p class="text-muted small mb-0">Per {{ $chart['period'] }} · Sesuai periode laporan</p>
                @endif
            </div>
            @if($points)
                <div class="btn-group" role="group" aria-label="Data grafik">
                    <button type="button" class="btn btn-sm btn-success" data-sales-metric="revenue" aria-pressed="true">Omzet</button>
                    <button type="button" class="btn btn-sm btn-outline-success" data-sales-metric="transactions" aria-pressed="false">Transaksi</button>
                </div>
            @endif
        </div>

        @if(!$points)
            <div class="text-center text-muted py-4">Tidak ada transaksi pada periode yang dipilih.</div>
        @else
            <div class="sales-chart-panel">
                <div class="sales-chart-axis" aria-hidden="true">
                    <span data-axis-max @if($maximum == $minimum) hidden @endif>{{ $money($maximum) }}</span>
                    <span data-axis-zero style="top: {{ $zero }}%;" @if($minimum === 0.0 || $minimum === 0 || $maximum === 0.0 || $maximum === 0) hidden @endif>0</span>
                    <span data-axis-min>{{ $money($minimum) }}</span>
                </div>
                <div class="sales-chart-scroll" tabindex="0" aria-label="Grafik penjualan; geser untuk periode lainnya">
                    <div class="sales-chart-plot" data-period="{{ $chart['period'] }}" style="--zero-position: {{ $zero / 100 }};">
                        @foreach($points as $index => $point)
                            @php
                                $value = $point['revenue'];
                                $top = $zero - max(0, $value) / $span * 100;
                                $height = abs($value) / $span * 100;
                            @endphp
                            <button class="sales-chart-bar" type="button"
                                    data-date="{{ $point['date'] }}" data-revenue="{{ $value }}"
                                    data-transactions="{{ $point['transactions'] }}"
                                    data-negative="{{ $value < 0 ? 'true' : 'false' }}"
                                    aria-pressed="{{ $index === $selected ? 'true' : 'false' }}"
                                    aria-label="{{ $point['date'] }}: {{ $money($value) }}, {{ $formatValue($point['transactions']) }} transaksi"
                                    title="{{ $point['date'] }}: {{ $money($value) }}">
                                <span class="sales-chart-track" aria-hidden="true">
                                    <span class="sales-chart-segment" style="top: {{ $top }}%; height: {{ $height }}%;"></span>
                                </span>
                                <span class="sales-chart-label" aria-hidden="true">{{ $point['label'] }}</span>
                            </button>
                        @endforeach
                    </div>
                </div>
            </div>
            <p class="small text-muted mb-2">Pilih batang untuk rincian periode. Geser grafik bila diperlukan.</p>
            <div class="sales-chart-selection d-flex gap-3 flex-wrap justify-content-between align-items-center" role="status">
                <div>
                    <small class="text-muted">Periode dipilih</small>
                    <div class="fw-bold" data-selected-period>{{ $points[$selected]['date'] }}</div>
                </div>
                <div>
                    <small class="text-muted">Omzet</small>
                    <div class="fw-bold text-success" data-selected-revenue>{{ $money($points[$selected]['revenue']) }}</div>
                </div>
                <div>
                    <small class="text-muted">Transaksi</small>
                    <div class="fw-bold" data-selected-transactions>{{ $formatValue($points[$selected]['transactions']) }}</div>
                </div>
            </div>
            <details class="mt-3">
                <summary class="text-success fw-semibold">Data grafik</summary>
                <div class="table-responsive mt-2">
                    <table class="table table-sm mb-0">
                        <thead><tr><th scope="col">Periode</th><th scope="col" class="text-end">Omzet</th><th scope="col" class="text-end">Transaksi</th></tr></thead>
                        <tbody>
                            @foreach($points as $point)
                                <tr><td>{{ $point['date'] }}</td><td class="text-end">{{ $money($point['revenue']) }}</td><td class="text-end">{{ $formatValue($point['transactions']) }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </details>
        @endif
    </div>
</section>

@push('scripts')
<script>
(() => {
    const chart = document.getElementById('sales-report-chart');
    const bars = [...chart.querySelectorAll('.sales-chart-bar')];
    if (!bars.length) return;
    const toggles = [...chart.querySelectorAll('[data-sales-metric]')];
    const format = new Intl.NumberFormat('id-ID', {maximumFractionDigits: 2});
    const money = value => 'Rp ' + format.format(value);
    const number = value => format.format(value);
    const compact = new Intl.NumberFormat('id-ID', {notation: 'compact', maximumFractionDigits: 1});
    let selected = bars.find(bar => bar.getAttribute('aria-pressed') === 'true') || bars[0];
    let metric = 'revenue';

    function select(bar) {
        selected = bar;
        bars.forEach(item => item.setAttribute('aria-pressed', String(item === bar)));
        chart.querySelector('[data-selected-period]').textContent = bar.dataset.date;
        chart.querySelector('[data-selected-revenue]').textContent = money(Number(bar.dataset.revenue));
        chart.querySelector('[data-selected-transactions]').textContent = number(Number(bar.dataset.transactions));
    }

    function axisValue(value) {
        // Compact scale labels fit narrow screens; exact numbers remain selectable.
        return (metric === 'revenue' ? 'Rp ' : '') + compact.format(value);
    }

    function draw() {
        const values = bars.map(bar => Number(bar.dataset[metric]));
        const maximum = Math.max(0, ...values);
        const minimum = Math.min(0, ...values);
        const span = maximum - minimum || 1;
        const zero = maximum === 0 && minimum === 0 ? 1 : maximum / span;
        chart.querySelector('.sales-chart-plot').style.setProperty('--zero-position', zero);
        const maxLabel = chart.querySelector('[data-axis-max]');
        const minLabel = chart.querySelector('[data-axis-min]');
        const zeroLabel = chart.querySelector('[data-axis-zero]');
        maxLabel.textContent = axisValue(maximum);
        minLabel.textContent = axisValue(minimum);
        maxLabel.hidden = maximum === minimum;
        zeroLabel.hidden = minimum === 0 || maximum === 0;
        zeroLabel.style.top = (100 * zero) + '%';
        bars.forEach((bar, index) => {
            const value = values[index];
            const segment = bar.querySelector('.sales-chart-segment');
            segment.style.top = (zero - Math.max(value, 0) / span) * 100 + '%';
            segment.style.height = Math.abs(value) / span * 100 + '%';
            bar.dataset.negative = String(value < 0);
            bar.title = bar.dataset.date + ': ' + (metric === 'revenue' ? money(value) : number(value) + ' transaksi');
        });
        toggles.forEach(button => {
            const active = button.dataset.salesMetric === metric;
            button.setAttribute('aria-pressed', String(active));
            button.classList.toggle('btn-success', active);
            button.classList.toggle('btn-outline-success', !active);
        });
    }

    bars.forEach(bar => bar.addEventListener('click', () => select(bar)));
    toggles.forEach(button => button.addEventListener('click', () => {
        metric = button.dataset.salesMetric;
        draw();
    }));

    draw();
    const scroller = chart.querySelector('.sales-chart-scroll');
    // On a narrow screen, begin near the most recent period containing sales.
    scroller.scrollLeft = Math.max(0, selected.offsetLeft + selected.offsetWidth - scroller.clientWidth);
})();
</script>
@endpush
