<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePenggunaRequest extends FormRequest
{
    public function authorize(): bool
    {
        $actor = $this->user()?->loadMissing('role');
        $target = $this->route('pengguna');
        if ($actor === null || $target === null) {
            return false;
        }

        $actorRole = $actor->role?->nama_role;
        if (! in_array($actorRole, ['Owner', 'Admin'], true)) {
            return false;
        }

        $isSelf = (int) $actor->id_pengguna === (int) $target->id_pengguna;
        $targetIsOwner = $target->loadMissing('role')->role?->nama_role === 'Owner';

        // Admin may only edit Admin/Kasir accounts and never change a role.
        if ($actorRole === 'Admin' && ($targetIsOwner || $this->has('id_role'))) {
            return false;
        }

        // An Owner may not change their own role.
        if ($isSelf && $this->has('id_role')) {
            return false;
        }

        // Password changes are profile changes and are limited to the current account.
        if (! $isSelf && $this->has('password')) {
            return false;
        }

        return true;
    }

    public function rules(): array
    {
        $id = $this->route('pengguna')?->id_pengguna;

        return ['id_role' => ['sometimes', 'required', 'integer', 'exists:role,id_role'], 'username' => ['sometimes', 'required', 'string', 'max:50', Rule::unique('pengguna', 'username')->ignore($id, 'id_pengguna')], 'password' => ['sometimes', 'nullable', 'string', 'min:8', 'max:255'], 'nama_lengkap' => ['sometimes', 'required', 'string', 'max:100'], 'email' => ['sometimes', 'nullable', 'email', 'max:100', Rule::unique('pengguna', 'email')->ignore($id, 'id_pengguna')]];
    }
}
