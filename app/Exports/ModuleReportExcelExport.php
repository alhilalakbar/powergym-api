<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class ModuleReportExcelExport implements Export, FromArray, WithStyles, WithTitle
{
    public function __construct(private string $title, private array $summary, private array $rows) {}

    public function title(): string
    {
        return $this->title;
    }

    public function array(): array
    {
        $result = [['Laporan' => $this->title], ['Ringkasan', 'Nilai']];
        foreach ($this->summary as $key => $value) {
            if (is_scalar($value) || $value === null) {
                $result[] = [$key, is_numeric($value) ? (float) $value : $value];
            }
        }
        if ($this->rows !== []) {
            $result[] = [];
            $result[] = array_keys($this->rows[0]);
            foreach ($this->rows as $row) {
                $result[] = array_values($row);
            }
        }

        return $result;
    }

    public function styles(Worksheet $sheet): ?array
    {
        $sheet->getStyle('1:2')->getFont()->setBold(true);
        $sheet->freezePane('A3');
        foreach (range('A', 'Z') as $column) {
            $sheet->getColumnDimension($column)->setAutoSize(true);
        }

        return null;
    }
}
