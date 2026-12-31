<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;
use Throwable;

final class SalesReportExcel
{
    // Keep exports suitable for Cloud Shell; unlike printing, Excel supports
    // large reports. Never silently truncate a filtered report.
    public const MAX_TRANSACTIONS = 50000;

    public function create(array $summary, iterable $sales, array $chart, array $topMedicines): string
    {
        $path = tempnam(sys_get_temp_dir(), 'apotek-excel-');
        if ($path === false) {
            throw new RuntimeException('Tidak dapat menyiapkan file Excel.');
        }
        $writer = null;
        try {
            if (!chmod($path, 0600)) {
                throw new RuntimeException('Tidak dapat mengamankan file sementara.');
            }
            $writer = new XlsxWriter($path);
            $writer->addSheet('Ringkasan', [30, 65], [
                [['APOTEK INTAN FARMA', XlsxWriter::TITLE]],
                [['Laporan Penjualan', XlsxWriter::TITLE]],
                [],
                [['Periode', XlsxWriter::LABEL], $summary['periodLabel']],
                [['Tanggal awal', XlsxWriter::LABEL], $summary['startDate'] ?? 'Awal data'],
                [['Tanggal akhir', XlsxWriter::LABEL], $summary['endDate'] ?? 'Akhir data'],
                [['Petugas', XlsxWriter::LABEL], $summary['cashierLabel']],
                [],
                [['Jumlah transaksi', XlsxWriter::LABEL], [$summary['totalTransaksi'], XlsxWriter::INTEGER]],
                [['Jumlah unit terjual', XlsxWriter::LABEL], [$summary['totalItem'], XlsxWriter::INTEGER]],
                [['Total penjualan', XlsxWriter::LABEL], [$summary['totalPenjualan'], XlsxWriter::MONEY]],
                [['Total harga modal', XlsxWriter::LABEL], [$summary['totalModal'], XlsxWriter::MONEY]],
                [['Laba kotor', XlsxWriter::LABEL], [$summary['labaKotor'], XlsxWriter::MONEY]],
                [['Transaksi tanpa detail', XlsxWriter::LABEL], [$summary['missingDetails'], XlsxWriter::INTEGER]],
                ['Catatan', 'Laba kotor = penjualan bersih dikurangi harga modal obat terjual, sebelum biaya operasional.'],
                ...($summary['missingDetails'] > 0 ? [['Peringatan', 'Ada transaksi tanpa detail obat. Harga modal dan laba kotor perlu diverifikasi.']] : []),
                ['Dibuat', self::dateCell(now()->toDateTimeString())],
            ]);
            $writer->addSheet('Rincian Transaksi', [8, 23, 45, 30, 14, 21, 21, 21], $this->salesRows($sales), true);
            $writer->addSheet('Tren Penjualan', [22, 18, 22, 22, 22], $this->trendRows($chart), true);
            $writer->addSheet('Obat Terlaris', [12, 22, 42, 18, 16], $this->medicineRows($topMedicines), true);
            $writer->finish();
            clearstatcache(true, $path);
            return $path;
        } catch (Throwable $exception) {
            $writer?->close();
            @unlink($path);
            throw $exception;
        }
    }

    private function salesRows(iterable $sales): iterable
    {
        yield $this->header(['No.', 'Tanggal', 'No. Nota', 'Petugas', 'Jml. Unit', 'Penjualan', 'Modal', 'Laba Kotor']);
        $number = 0;
        foreach ($sales as $sale) {
            $revenue = round((float) $sale->total, 2);
            $cost = round((float) $sale->cost_total, 2);
            yield [
                [++$number, XlsxWriter::INTEGER],
                self::dateCell($sale->sold_at),
                $sale->invoice_number,
                $sale->cashier_name ?? 'Petugas #'.$sale->user_id,
                [(int) $sale->unit_count, XlsxWriter::INTEGER],
                [$revenue, XlsxWriter::MONEY],
                [$cost, XlsxWriter::MONEY],
                [round($revenue - $cost, 2), XlsxWriter::MONEY],
            ];
        }
    }

    private function trendRows(array $chart): iterable
    {
        yield $this->header(['Periode', 'Jumlah Transaksi', 'Penjualan', 'Harga Modal', 'Laba Kotor']);
        foreach ($chart['points'] as $point) {
            yield [
                $point['date'], [$point['transactions'], XlsxWriter::INTEGER],
                [$point['revenue'], XlsxWriter::MONEY], [$point['cost'], XlsxWriter::MONEY],
                [$point['profit'], XlsxWriter::MONEY],
            ];
        }
    }

    private function medicineRows(array $topMedicines): iterable
    {
        yield $this->header(['Peringkat', 'Kode Obat', 'Nama Obat', 'Unit Terjual', 'Satuan']);
        foreach ($topMedicines as $index => $medicine) {
            yield [
                [$index + 1, XlsxWriter::INTEGER], $medicine['code'], $medicine['name'],
                [$medicine['quantity'], XlsxWriter::INTEGER], $medicine['unit'],
            ];
        }
    }

    private function header(array $labels): array
    {
        return array_map(fn (string $label) => [$label, XlsxWriter::HEADER], $labels);
    }

    private static function dateCell(?string $value): array
    {
        if (!$value) {
            return [null, 0];
        }
        $local = CarbonImmutable::parse($value, config('app.timezone'))->setTimezone(config('app.timezone'));
        if ($local->year < 1900 || $local->toDateString() < '1900-03-01') {
            return [$local->format('d/m/Y H:i'), 0];
        }
        // Excel serial dates store the local wall clock without a time zone.
        $wallClock = new DateTimeImmutable($local->format('Y-m-d H:i:s'), new DateTimeZone('UTC'));
        return [$wallClock->getTimestamp() / 86400 + 25569, XlsxWriter::DATE_TIME];
    }
}
