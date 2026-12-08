<?php

namespace App\Exports;

use Carbon\CarbonImmutable;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class ReportExcelExport implements Export, WithMultipleSheets
{
    public function __construct(private array $data) {}

    public function sheets(): array
    {
        return [
            new ReportExcelSheet('Ringkasan', $this->summaryRows(
                $this->data['summary'] ?? [],
                $this->data['trend'] ?? [],
                $this->data['comparison'] ?? [],
            )),
            new ReportExcelSheet('Penjualan Produk', $this->data['transactions']['sales'] ?? []),
            new ReportExcelSheet('Membership', $this->data['transactions']['membership'] ?? []),
            new ReportExcelSheet('Kunjungan Non-member', $this->data['transactions']['visits'] ?? []),
            new ReportExcelSheet('Analisis Produk', $this->data['products'] ?? []),
            new ReportExcelSheet('Metode Pembayaran', $this->flattenMethods($this->data['payment_methods'] ?? [])),
        ];
    }

    private function summaryRows(array $summary, array $trend, array $comparison): array
    {
        $rows = [];
        foreach ($summary as $key => $value) {
            if (is_scalar($value) || $value === null) {
                $rows[] = ['indikator' => $key, 'nilai' => is_numeric($value) ? (float) $value : $value];
            }
        }
        foreach ($comparison as $key => $value) {
            if (is_scalar($value) || $value === null) {
                $rows[] = ['indikator' => 'comparison_'.$key, 'nilai' => is_numeric($value) ? (float) $value : $value];
            }
        }
        foreach ($trend as $item) {
            $rows[] = ['indikator' => 'trend_'.$item['period'], 'nilai' => $item['total_revenue'] ?? null];
        }

        return $rows;
    }

    private function flattenMethods(array $methods): array
    {
        $rows = [];
        foreach ($methods as $category => $items) {
            foreach ($items as $item) {
                $rows[] = ['kategori' => $category, ...$item];
            }
        }

        return $rows;
    }
}

class ReportExcelSheet implements FromArray, WithStyles, WithTitle
{
    public function __construct(private string $title, private array $rows) {}

    public function title(): string
    {
        return $this->title;
    }

    public function styles(Worksheet $sheet): ?array
    {
        $sheet->getStyle('1:1')->getFont()->setBold(true)->getColor()->setARGB('FFFFFFFF');
        $sheet->getStyle('1:1')->getFill()->setFillType('solid')->getStartColor()->setARGB('FF365F7D');
        $sheet->freezePane('A2');
        foreach (range('A', 'Z') as $column) {
            $sheet->getColumnDimension($column)->setAutoSize(true);
        }

        return null;
    }

    public function array(): array
    {
        if ($this->rows === []) {
            return [['Tidak ada transaksi']];
        }
        $headers = array_keys((array) $this->rows[0]);

        return [$headers, ...array_map(fn ($row) => array_map(fn ($value, $key) => $this->cell($value, $key), (array) $row, array_keys((array) $row)), $this->rows)];
    }

    private function cell(mixed $value, string|int $key): mixed
    {
        if (is_string($value) && in_array($key, ['amount', 'revenue', 'hpp', 'profit', 'total_revenue', 'product_revenue', 'membership_revenue', 'visit_revenue', 'total_hpp', 'product_profit', 'percentage'], true)) {
            return (float) $value;
        }
        if (is_string($value) && in_array($key, ['paid_at', 'tanggal_pembayaran', 'tanggal_kunjungan'], true) && $value !== '') {
            return CarbonImmutable::parse($value, 'Asia/Jakarta')->toDateTime();
        }

        return $value;
    }
}
