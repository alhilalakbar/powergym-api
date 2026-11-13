<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ReportExportResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id_report_export,
            'owner' => [
                'id' => $this->pengguna?->id_pengguna,
                'name' => $this->pengguna?->nama_lengkap,
            ],
            'format' => $this->format,
            'period' => $this->periode,
            'category' => $this->kategori,
            'module' => is_array($this->kategori) ? ($this->kategori['module'] ?? null) : null,
            'report_sections' => $this->bagian_laporan,
            'exported_at' => $this->created_at?->toISOString(true),
        ];
    }
}
