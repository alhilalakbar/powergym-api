<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateOwnProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        $id = $this->user()?->id_pengguna;

        return [
            'nama_lengkap' => ['sometimes', 'required', 'string', 'max:100'],
            'email' => ['sometimes', 'nullable', 'email', 'max:100', Rule::unique('pengguna', 'email')->ignore($id, 'id_pengguna')],
            'username' => ['sometimes', 'required', 'string', 'max:50', Rule::unique('pengguna', 'username')->ignore($id, 'id_pengguna')],
        ];
    }
}
