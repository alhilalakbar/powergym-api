<?php

namespace App\Http\Requests\Api\V1;

use App\Models\Pengguna;
use Illuminate\Foundation\Http\FormRequest;

class ResetPenggunaPasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        $actor = $this->user()?->loadMissing('role');
        $target = $this->route('pengguna');

        return $actor?->role?->nama_role === 'Owner'
            && $target instanceof Pengguna
            && in_array($target->loadMissing('role')->role?->nama_role, ['Admin', 'Kasir'], true);
    }

    public function rules(): array
    {
        return [];
    }
}
