<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class IndexMemberCheckinRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'id_member' => ['sometimes', 'integer', 'exists:members,id_member'],
            'uuid_kartu' => ['sometimes', 'string', 'max:100'],
            'id_rfid_cards' => ['sometimes', 'integer', 'exists:rfid_cards,id_rfid_cards'],
            'date_from' => ['sometimes', 'date_format:Y-m-d'],
            'date_to' => ['sometimes', 'date_format:Y-m-d'],
            'id_pengguna' => ['sometimes', 'integer', 'exists:pengguna,id_pengguna'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($this->filled('date_from') && $this->filled('date_to') && $this->input('date_from') > $this->input('date_to')) {
                $validator->errors()->add('date_from', 'date_from tidak boleh melebihi date_to.');
            }
        });
    }
}
