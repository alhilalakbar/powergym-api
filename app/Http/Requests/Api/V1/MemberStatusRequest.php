<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class MemberStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'uuid_kartu' => ['nullable', 'string', 'max:100'],
            'kode_member' => ['nullable', 'string', 'max:30'],
            'id_member' => ['nullable', 'integer', 'exists:members,id_member'],
        ];
    }

    protected function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            $present = collect(['uuid_kartu', 'kode_member', 'id_member'])
                ->filter(fn (string $key): bool => $this->filled($key));
            if ($present->count() !== 1) {
                $validator->errors()->add('search', 'Gunakan tepat satu parameter pencarian.');
            }
        });
    }
}
