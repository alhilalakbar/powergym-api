<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\{Export, FromArray, WithMultipleSheets, WithStyles, WithTitle};
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class PurchasingReportExcelExport implements Export, WithMultipleSheets
{
    public function __construct(private array $rows) {}

    public function sheets(): array
    {
        return [new PurchasingReportExcelSheet('Riwayat Pembelian', $this->rows)];
    }
}

class PurchasingReportExcelSheet implements FromArray, WithStyles, WithTitle
{
    public function __construct(private string $title, private array $rows) {}
    public function title(): string { return $this->title; }
    public function styles(Worksheet $sheet): ?array
    {
        $sheet->getStyle('1:1')->getFont()->setBold(true)->getColor()->setARGB('FFFFFFFF');
        $sheet->getStyle('1:1')->getFill()->setFillType('solid')->getStartColor()->setARGB('FF365F7D');
        $sheet->freezePane('A2');
        foreach (range('A', 'Z') as $column) $sheet->getColumnDimension($column)->setAutoSize(true);
        return null;
    }
    public function array(): array
    {
        if ($this->rows === []) return [['Tidak ada laporan pembelian stok']];
        $headers = array_keys($this->rows[0]);
        return [$headers, ...$this->rows];
    }
}
