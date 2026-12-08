<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FcmDeviceToken extends Model
{
    protected $table = 'fcm_device_tokens';

    protected $primaryKey = 'id_fcm_device_token';

    protected $fillable = ['id_pengguna', 'token', 'platform', 'device_id', 'last_seen_at', 'revoked_at'];

    protected $casts = ['last_seen_at' => 'datetime', 'revoked_at' => 'datetime'];

    public function pengguna(): BelongsTo
    {
        return $this->belongsTo(Pengguna::class, 'id_pengguna', 'id_pengguna');
    }
}
