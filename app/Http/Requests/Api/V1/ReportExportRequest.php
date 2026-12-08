<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class ReportExportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['format' => $this->route('format')]);
    }

    public function rules(): array
    {
        return [
            'format' => ['required', 'in:pdf,xlsx'],
            'module' => ['sometimes', 'in:sales,revenue,membership,inventory,legacy'],
            'start' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'end' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after_or_equal:start'],
            'category' => ['sometimes', 'in:all,sales,membership,visits'],
            'sections' => ['sometimes', 'array', 'min:1'],
            'sections.*' => ['in:summary,trend,comparison,products,payment_methods,transactions'],
        ];
    }
}
