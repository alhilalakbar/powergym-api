<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class CheckinReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'start' => ['sometimes', 'date_format:Y-m-d'],
            'end' => ['sometimes', 'date_format:Y-m-d'],
            'id_member' => ['sometimes', 'integer', 'exists:members,id_member'],
            'id_pengguna' => ['sometimes', 'integer', 'exists:pengguna,id_pengguna'],
            'id_rfid_cards' => ['sometimes', 'integer', 'exists:rfid_cards,id_rfid_cards'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'in:10,20,50,100'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($this->filled('start') xor $this->filled('end')) {
                $validator->errors()->add('period', 'start dan end harus diisi bersama.');
            } elseif ($this->filled('start') && $this->input('start') > $this->input('end')) {
                $validator->errors()->add('start', 'start tidak boleh melebihi end.');
            }
        });
    }
}
