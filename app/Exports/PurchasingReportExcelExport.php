<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class PurchasingReportExcelExport implements Export, WithMultipleSheets
{
    public function __construct(private array $rows) {}

    public function sheets(): array
    {
        $summary = array_map(static function (array $row): array {
            unset($row['details'], $row['receipts']);

            return $row;
        }, $this->rows);
        $details = [];
        $receipts = [];
        foreach ($this->rows as $row) {
            foreach ($row['details'] ?? [] as $detail) {
                $details[] = [
                    'kode_pembelian' => $row['kode_pembelian'],
                    'supplier' => $row['supplier'],
                    ...$detail,
                ];
            }
            foreach ($row['receipts'] ?? [] as $receipt) {
                foreach ($receipt['details'] ?? [] as $detail) {
                    $receipts[] = [
                        'kode_pembelian' => $row['kode_pembelian'],
                        'kode_penerimaan' => $receipt['kode_penerimaan'],
                        'tanggal_penerimaan' => $receipt['tanggal_penerimaan'],
                        ...$detail,
                    ];
                }
            }
        }

        return [
            new PurchasingReportExcelSheet('Riwayat Pembelian', $summary),
            new PurchasingReportExcelSheet('Detail Produk', $details),
            new PurchasingReportExcelSheet('Detail Penerimaan', $receipts),
        ];
    }
}

class PurchasingReportExcelSheet implements FromArray, WithStyles, WithTitle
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
            return [['Tidak ada laporan pembelian stok']];
        }
        $headers = array_keys($this->rows[0]);

        return [$headers, ...$this->rows];
    }
}
