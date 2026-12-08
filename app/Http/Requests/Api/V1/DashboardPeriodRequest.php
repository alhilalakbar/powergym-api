<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class DashboardPeriodRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'period' => ['sometimes', 'in:today,last_7_days,current_month,custom'],
            'start' => ['sometimes', 'date_format:Y-m-d'],
            'end' => ['sometimes', 'date_format:Y-m-d'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $period = $this->input('period', 'today');
            $hasStart = $this->filled('start');
            $hasEnd = $this->filled('end');

            if ($period === 'custom' && ($hasStart xor $hasEnd)) {
                $validator->errors()->add('period', 'start dan end harus diisi bersama untuk periode custom.');
            } elseif ($period === 'custom' && ! $hasStart && ! $hasEnd) {
                $validator->errors()->add('period', 'start dan end wajib diisi untuk periode custom.');
            }

            if ($hasStart && $hasEnd && $this->input('start') > $this->input('end')) {
                $validator->errors()->add('start', 'start tidak boleh melebihi end.');
            }
        });
    }
}
