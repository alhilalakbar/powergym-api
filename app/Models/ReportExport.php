<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReportExport extends Model
{
    protected $table = 'report_exports';

    protected $primaryKey = 'id_report_export';

    public const CREATED_AT = 'created_at';

    public const UPDATED_AT = null;

    protected $fillable = [
        'id_pengguna',
        'format',
        'periode',
        'kategori',
        'bagian_laporan',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'periode' => 'array',
            'kategori' => 'array',
            'bagian_laporan' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function pengguna(): BelongsTo
    {
        return $this->belongsTo(Pengguna::class, 'id_pengguna', 'id_pengguna');
    }
}
