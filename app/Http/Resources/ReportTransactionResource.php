<?php

namespace App\Http\Resources;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ReportTransactionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $paidAt = $this->paid_at;

        return [
            'id' => $this->id,
            'code' => $this->code,
            'amount' => $this->amount,
            'method' => $this->method,
            'status' => $this->status,
            'paid_at' => $paidAt === null ? null : CarbonImmutable::createFromFormat('Y-m-d H:i:s', $paidAt, 'Asia/Jakarta')->toISOString(true),
            'kode_member' => property_exists($this->resource, 'kode_member')
                ? $this->resource->kode_member
                : null,
            'nama_member' => property_exists($this->resource, 'nama_member')
                ? $this->resource->nama_member
                : null,
        ];
    }
}
