<?php

namespace App\Exports;

use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;

class ReportPdfExport
{
    public function __construct(private array $data, private string $owner, private string $exportedAt) {}

    public function response(): Response
    {
        return Pdf::loadView('reports.pdf', ['report' => $this->data, 'owner' => $this->owner, 'exportedAt' => $this->exportedAt])
            ->setPaper('a4', 'landscape')->download('laporan-power-gym.pdf');
    }
}
