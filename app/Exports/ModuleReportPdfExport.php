<?php

namespace App\Exports;

use Barryvdh\DomPDF\Facade\Pdf;

class ModuleReportPdfExport
{
    public function __construct(private string $title, private array $summary, private array $rows, private string $owner, private string $exportedAt) {}

    public function response()
    {
        return Pdf::loadView('reports/module-pdf', ['title' => $this->title, 'summary' => $this->summary, 'rows' => $this->rows, 'owner' => $this->owner, 'exportedAt' => $this->exportedAt])->setPaper('a4', 'landscape')->download('laporan-'.strtolower(str_replace(' ', '-', $this->title)).'.pdf');
    }
}
