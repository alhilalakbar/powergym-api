<?php

namespace App\Http\Requests\Api\V1;

use App\Models\Role;
use Illuminate\Foundation\Http\FormRequest;

class StorePenggunaRequest extends FormRequest
{
    public function authorize(): bool
    {
        $actor = $this->user()?->loadMissing('role');
        if ($actor?->role?->nama_role === 'Owner') {
            return true;
        }
        if ($actor?->role?->nama_role !== 'Admin') {
            return false;
        }

        $role = Role::find($this->input('id_role'));
        // Let the Form Request rules return 422 for an invalid/nonexistent role.
        if ($role === null) {
            return true;
        }

        return $role?->nama_role !== 'Owner';
    }

    public function rules(): array
    {
        return ['id_role' => ['required', 'integer', 'exists:role,id_role'], 'username' => ['required', 'string', 'max:50', 'unique:pengguna,username'], 'password' => ['required', 'string', 'min:8', 'max:255'], 'nama_lengkap' => ['required', 'string', 'max:100'], 'email' => ['nullable', 'email', 'max:100', 'unique:pengguna,email']];
    }
}
